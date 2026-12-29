<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\HttpException;
use App\Support\LogSanitizer;
use Closure;
use finfo;
use InvalidArgumentException;
use RuntimeException;

/**
 * Validates and persists uploaded room and maintenance-report images outside src/
 * with random filenames, finfo MIME inspection, getimagesize sanity checks,
 * allowlisted subdirectories, and traversal-safe cleanup.
 */
final class UploadService
{
    public const SUBDIR_ROOMS = 'rooms';
    public const SUBDIR_REPORTS = 'reports';

    /** @var list<string> */
    public const ALLOWED_SUBDIRECTORIES = [
        self::SUBDIR_ROOMS,
        self::SUBDIR_REPORTS,
    ];

    /** @var array<string, string> */
    public const ALLOWED_MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var list<string> */
    private const ALLOWED_CLIENT_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
    ];

    /** @var array<string, int> */
    private const MIME_TO_IMAGE_TYPE = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    public const DEFAULT_MAX_BYTES = 5 * 1024 * 1024;
    public const DEFAULT_MAX_DIMENSION = 4096;
    public const DEFAULT_PUBLIC_PREFIX = '/uploads';

    private readonly string $baseDirectory;
    private readonly string $publicPrefix;

    /** @var Closure(string): bool */
    private readonly Closure $uploadedFileCheck;

    /** @var Closure(string, string): bool */
    private readonly Closure $moveUploadedFile;

    /**
     * @param (callable(string): bool)|null $uploadedFileCheck
     * @param (callable(string, string): bool)|null $moveUploadedFile
     */
    public function __construct(
        string $baseDirectory,
        private readonly Translator $translator,
        private readonly int $maxBytes = self::DEFAULT_MAX_BYTES,
        string $publicPrefix = self::DEFAULT_PUBLIC_PREFIX,
        private readonly int $maxDimension = self::DEFAULT_MAX_DIMENSION,
        ?callable $uploadedFileCheck = null,
        ?callable $moveUploadedFile = null,
    ) {
        if ($baseDirectory === '' || str_contains($baseDirectory, "\0")) {
            throw new InvalidArgumentException('Upload base directory must be a valid non-empty path.');
        }

        $normalizedBase = rtrim($baseDirectory, "/\\");
        if ($normalizedBase === '') {
            throw new InvalidArgumentException('Upload base directory cannot resolve to filesystem root.');
        }

        if ($this->maxBytes <= 0) {
            throw new InvalidArgumentException('Upload maximum file size must be positive.');
        }

        if ($this->maxDimension <= 0) {
            throw new InvalidArgumentException('Upload maximum image dimension must be positive.');
        }

        $normalizedPrefix = '/' . trim($publicPrefix, '/');
        if (preg_match('/^\/[a-z0-9_-]+(?:\/[a-z0-9_-]+)*\z/', $normalizedPrefix) !== 1) {
            throw new InvalidArgumentException('Upload public prefix must be a root-relative ASCII path.');
        }

        $this->baseDirectory = $normalizedBase;
        $this->publicPrefix = $normalizedPrefix;
        $this->uploadedFileCheck = $uploadedFileCheck !== null
            ? Closure::fromCallable($uploadedFileCheck)
            : static fn (string $path): bool => is_uploaded_file($path);
        $this->moveUploadedFile = $moveUploadedFile !== null
            ? Closure::fromCallable($moveUploadedFile)
            : static fn (string $from, string $to): bool => move_uploaded_file($from, $to);
    }

    /**
     * Determine whether an incoming $_FILES entry represents an upload attempt
     * (including oversized or malformed attempts that storeImage() must reject).
     *
     * @param array<string, mixed>|null $file
     */
    public function hasUploadedFile(?array $file): bool
    {
        if ($file === null || $file === []) {
            return false;
        }

        if (!array_key_exists('error', $file)) {
            return true;
        }

        if (!is_int($file['error'])) {
            return true;
        }

        return $file['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * Validate and store an uploaded image inside an allowlisted subdirectory.
     *
     * Returns only the canonical root-relative public URL path (e.g. /uploads/rooms/<32-hex>.jpg).
     *
     * @param array<string, mixed> $file Single entry from $_FILES.
     */
    public function storeImage(array $file, string $subdirectory, string $fieldName = 'photo'): string
    {
        if (!in_array($subdirectory, self::ALLOWED_SUBDIRECTORIES, true)) {
            throw new InvalidArgumentException('Unsupported upload subdirectory.');
        }

        $field = trim($fieldName) !== '' ? trim($fieldName) : 'photo';

        $this->validateUploadErrorCode($file, $field);
        $this->validateClientFilename($file, $field);
        $tmpPath = $this->validateTempFile($file, $field);
        $this->validateFileSize($tmpPath, $field);

        $detectedMime = $this->detectAndValidateMimeType($tmpPath, $field);
        $this->validateImageStructure($tmpPath, $detectedMime, $field);

        $extension = self::ALLOWED_MIME_TO_EXTENSION[$detectedMime];
        $targetDir = $this->ensureTargetDirectory($subdirectory);
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destinationPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

        if (file_exists($destinationPath)) {
            $filename = bin2hex(random_bytes(16)) . '.' . $extension;
            $destinationPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
        }

        $moved = ($this->moveUploadedFile)($tmpPath, $destinationPath);
        if (!$moved || is_link($destinationPath) || !is_file($destinationPath)) {
            $this->logStorageError('Failed to move uploaded file into target directory.', $subdirectory);
            throw new RuntimeException('Failed to store uploaded image.');
        }

        @chmod($destinationPath, 0644);

        return $this->publicPrefix . '/' . $subdirectory . '/' . $filename;
    }

    /**
     * Safely remove a previously stored managed upload without risking path traversal
     * or deleting static repository assets (such as /img/*).
     *
     * When $expectedSubdirectory is provided, deletion is additionally restricted to
     * that single allowlisted subdirectory (e.g. 'rooms' or 'reports').
     */
    public function delete(string $relativePath, ?string $expectedSubdirectory = null): void
    {
        if (
            $expectedSubdirectory !== null
            && !in_array($expectedSubdirectory, self::ALLOWED_SUBDIRECTORIES, true)
        ) {
            return;
        }

        $parsed = $this->parseManagedPath($relativePath);
        if ($parsed === null) {
            return;
        }

        if ($expectedSubdirectory !== null && $parsed['subdirectory'] !== $expectedSubdirectory) {
            return;
        }

        if (is_link($this->baseDirectory)) {
            return;
        }

        $baseReal = realpath($this->baseDirectory);
        if ($baseReal === false || !is_dir($baseReal)) {
            return;
        }

        $subdirPath = $baseReal . DIRECTORY_SEPARATOR . $parsed['subdirectory'];
        if (is_link($subdirPath)) {
            return;
        }

        $subdirReal = realpath($subdirPath);
        if ($subdirReal === false || $subdirReal !== $subdirPath || !is_dir($subdirReal)) {
            return;
        }

        $candidatePath = $subdirReal . DIRECTORY_SEPARATOR . $parsed['filename'];
        if (is_link($candidatePath)) {
            $this->logStorageError('Refused to unlink symlink in managed upload directory.', $parsed['subdirectory']);

            return;
        }

        if (!file_exists($candidatePath)) {
            return;
        }

        if (!is_file($candidatePath) || realpath($candidatePath) !== $candidatePath) {
            return;
        }

        if (!@unlink($candidatePath) && file_exists($candidatePath)) {
            $this->logStorageError(
                'Failed to delete managed upload: ' . $relativePath,
                $parsed['subdirectory'],
            );
        }
    }

    /**
     * Check whether a relative public path matches the strict canonical format
     * generated by this service (optionally restricted to one allowlisted subdirectory).
     */
    public function isManagedPath(string $relativePath, ?string $expectedSubdirectory = null): bool
    {
        if (
            $expectedSubdirectory !== null
            && !in_array($expectedSubdirectory, self::ALLOWED_SUBDIRECTORIES, true)
        ) {
            return false;
        }

        $parsed = $this->parseManagedPath($relativePath);
        if ($parsed === null) {
            return false;
        }

        if ($expectedSubdirectory !== null && $parsed['subdirectory'] !== $expectedSubdirectory) {
            return false;
        }

        return true;
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    public function maxDimension(): int
    {
        return $this->maxDimension;
    }

    public function publicPrefix(): string
    {
        return $this->publicPrefix;
    }

    /**
     * @param array<string, mixed> $file
     */
    private function validateUploadErrorCode(array $file, string $field): void
    {
        if (!isset($file['error']) || !is_int($file['error'])) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                return;

            case UPLOAD_ERR_NO_FILE:
                $this->failValidation($field, 'upload_missing', 'upload.error.no_file');

            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $this->failValidation(
                    $field,
                    'upload_too_large',
                    'upload.error.too_large',
                    ['max_mb' => $this->formatMaxMegabytes()],
                );

            case UPLOAD_ERR_PARTIAL:
                $this->failValidation($field, 'upload_partial', 'upload.error.partial');

            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                $this->logStorageError(
                    'PHP upload subsystem returned error code ' . $file['error'] . '.',
                    'system',
                );
                throw new RuntimeException('Server upload subsystem failed.');

            default:
                $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }
    }

    /**
     * Reject malformed client filenames or explicitly disallowed client extensions
     * (such as .php, .phtml, .svg, .html) even before reading file bytes.
     *
     * @param array<string, mixed> $file
     */
    private function validateClientFilename(array $file, string $field): void
    {
        if (!array_key_exists('name', $file) || $file['name'] === null) {
            return;
        }

        if (!is_string($file['name'])) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        $rawName = $file['name'];
        if ($rawName === '') {
            return;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $rawName) === 1) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        $trimmedName = rtrim($rawName, ". \t");
        $rawExtension = strtolower(trim((string) pathinfo($rawName, PATHINFO_EXTENSION)));
        $trimmedExtension = strtolower(trim((string) pathinfo($trimmedName, PATHINFO_EXTENSION)));

        foreach ([$rawExtension, $trimmedExtension] as $candidateExt) {
            if ($candidateExt !== '' && !in_array($candidateExt, self::ALLOWED_CLIENT_EXTENSIONS, true)) {
                $this->failValidation($field, 'upload_unsupported_type', 'upload.error.unsupported_type');
            }
        }
    }

    /**
     * @param array<string, mixed> $file
     */
    private function validateTempFile(array $file, string $field): string
    {
        if (!isset($file['tmp_name']) || !is_string($file['tmp_name'])) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        $tmpPath = $file['tmp_name'];
        if ($tmpPath === '' || str_contains($tmpPath, "\0")) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        if (!($this->uploadedFileCheck)($tmpPath)) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        if (is_link($tmpPath) || !is_file($tmpPath) || !is_readable($tmpPath)) {
            $this->failValidation($field, 'upload_invalid', 'upload.error.invalid_upload');
        }

        return $tmpPath;
    }

    private function validateFileSize(string $tmpPath, string $field): void
    {
        clearstatcache(true, $tmpPath);
        $actualSize = @filesize($tmpPath);

        if (!is_int($actualSize) || $actualSize <= 0) {
            $this->failValidation($field, 'upload_empty', 'upload.error.empty_file');
        }

        if ($actualSize > $this->maxBytes) {
            $this->failValidation(
                $field,
                'upload_too_large',
                'upload.error.too_large',
                ['max_mb' => $this->formatMaxMegabytes()],
            );
        }
    }

    private function detectAndValidateMimeType(string $tmpPath, string $field): string
    {
        if (!class_exists(finfo::class)) {
            $this->logStorageError('PHP fileinfo extension is unavailable.', 'system');
            throw new RuntimeException('Fileinfo extension is required for uploads.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($tmpPath);
        $normalized = is_string($detected) ? strtolower(trim($detected)) : '';

        if (!isset(self::ALLOWED_MIME_TO_EXTENSION[$normalized])) {
            $this->failValidation($field, 'upload_unsupported_type', 'upload.error.unsupported_type');
        }

        return $normalized;
    }

    private function validateImageStructure(string $tmpPath, string $detectedMime, string $field): void
    {
        $imageInfo = @getimagesize($tmpPath);
        if (!is_array($imageInfo)) {
            $this->failValidation($field, 'upload_invalid_image', 'upload.error.invalid_image');
        }

        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        $imageType = (int) ($imageInfo[2] ?? 0);
        $imageMime = strtolower(trim((string) ($imageInfo['mime'] ?? '')));

        if ($width < 1 || $height < 1) {
            $this->failValidation($field, 'upload_invalid_image', 'upload.error.invalid_image');
        }

        $expectedImageType = self::MIME_TO_IMAGE_TYPE[$detectedMime] ?? null;
        if ($expectedImageType === null || $imageType !== $expectedImageType || $imageMime !== $detectedMime) {
            $this->failValidation($field, 'upload_unsupported_type', 'upload.error.unsupported_type');
        }

        if ($width > $this->maxDimension || $height > $this->maxDimension) {
            $this->failValidation(
                $field,
                'upload_dimensions_too_large',
                'upload.error.dimensions_too_large',
                ['max_px' => $this->maxDimension],
            );
        }
    }

    private function ensureTargetDirectory(string $subdirectory): string
    {
        if (is_link($this->baseDirectory) || !is_dir($this->baseDirectory)) {
            $this->logStorageError('Upload base directory is missing or invalid.', $subdirectory);
            throw new RuntimeException('Upload storage directory is unavailable.');
        }

        $baseReal = realpath($this->baseDirectory);
        if ($baseReal === false || !is_dir($baseReal)) {
            $this->logStorageError('Upload base directory could not be resolved.', $subdirectory);
            throw new RuntimeException('Upload storage directory is unavailable.');
        }

        $targetDir = $baseReal . DIRECTORY_SEPARATOR . $subdirectory;
        if (!is_dir($targetDir)) {
            if (!@mkdir($targetDir, 0755, false) && !is_dir($targetDir)) {
                $this->logStorageError('Unable to create upload subdirectory.', $subdirectory);
                throw new RuntimeException('Upload target subdirectory could not be created.');
            }
            @chmod($targetDir, 0755);
        }

        if (is_link($targetDir)) {
            $this->logStorageError('Upload subdirectory must not be a symbolic link.', $subdirectory);
            throw new RuntimeException('Upload target subdirectory is invalid.');
        }

        $targetReal = realpath($targetDir);
        if ($targetReal === false || $targetReal !== $targetDir || !is_writable($targetReal)) {
            $this->logStorageError('Upload subdirectory is not writable.', $subdirectory);
            throw new RuntimeException('Upload target subdirectory is not writable.');
        }

        return $targetReal;
    }

    /**
     * @return array{subdirectory: string, filename: string}|null
     */
    private function parseManagedPath(string $relativePath): ?array
    {
        if ($relativePath === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $relativePath) === 1) {
            return null;
        }

        $prefixPattern = preg_quote($this->publicPrefix, '#');
        $subdirPattern = implode(
            '|',
            array_map(static fn (string $dir): string => preg_quote($dir, '#'), self::ALLOWED_SUBDIRECTORIES),
        );
        $extPattern = implode(
            '|',
            array_map(
                static fn (string $ext): string => preg_quote($ext, '#'),
                array_values(self::ALLOWED_MIME_TO_EXTENSION),
            ),
        );

        $pattern = '#^' . $prefixPattern . '/(' . $subdirPattern . ')/([0-9a-f]{32}\.(?:' . $extPattern . '))\z#';
        if (preg_match($pattern, $relativePath, $matches) !== 1) {
            return null;
        }

        return [
            'subdirectory' => $matches[1],
            'filename' => $matches[2],
        ];
    }

    private function formatMaxMegabytes(): string
    {
        $megabytes = $this->maxBytes / (1024 * 1024);
        if ($this->maxBytes % (1024 * 1024) === 0) {
            return (string) (int) $megabytes;
        }

        return rtrim(rtrim(number_format($megabytes, 2, '.', ''), '0'), '.');
    }

    /**
     * @param array<string, string|int|float> $messageParams
     */
    private function failValidation(
        string $field,
        string $errorCode,
        string $messageKey,
        array $messageParams = [],
    ): never {
        $message = $this->translator->trans($messageKey, $messageParams);

        throw HttpException::unprocessableEntity(
            [$field => $message],
            $message,
            $errorCode,
            $messageKey,
            $messageParams,
        );
    }

    private function logStorageError(string $message, string $context): void
    {
        error_log(sprintf(
            '[Portal][Upload][%s] %s',
            LogSanitizer::sanitizeSingleLine($context, 32),
            LogSanitizer::redactAndSanitize($message, 300),
        ));
    }
}
