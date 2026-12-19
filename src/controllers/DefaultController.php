<?php

declare(strict_types=1);

namespace App\Controller;

use Throwable;

final class DefaultController extends AppController
{
    public function notFound(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $this->render('not-found', [
            'pageTitle' => $this->trans('error.heading_404'),
        ]);
    }

    public function forbidden(?string $message = null): void
    {
        if (!headers_sent()) {
            http_response_code(403);
        }

        $this->render('forbidden', [
            'pageTitle' => $this->trans('error.heading_403'),
            'errorMessage' => $message,
        ]);
    }

    public function renderFallbackError(int $statusCode, string $heading, string $message): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            http_response_code($statusCode);
        }

        try {
            $lang = $this->locale();
            $backHomeLabel = $this->trans('common.back_home');
        } catch (Throwable) {
            $lang = 'en';
            $backHomeLabel = 'Back to home page';
        }

        $safeLang = htmlspecialchars($lang, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars((string) $statusCode, ENT_QUOTES, 'UTF-8');
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $safeBackHome = htmlspecialchars($backHomeLabel, ENT_QUOTES, 'UTF-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="{$safeLang}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{$safeCode} - {$safeHeading}</title>
</head>
<body>
    <main>
        <h1>{$safeCode} — {$safeHeading}</h1>
        <p>{$safeMessage}</p>
        <p><a href="/">{$safeBackHome}</a></p>
    </main>
</body>
</html>
HTML;
    }
}
