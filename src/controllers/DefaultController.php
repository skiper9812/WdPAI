<?php

declare(strict_types=1);

namespace App\Controller;

final class DefaultController extends AppController
{
    public function notFound(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $this->render('not-found', [
            'pageTitle' => 'Nie znaleziono strony',
        ]);
    }

    public function renderFallbackError(int $statusCode, string $heading, string $message): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            http_response_code($statusCode);
        }

        $safeCode = htmlspecialchars((string) $statusCode, ENT_QUOTES, 'UTF-8');
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{$safeCode} - {$safeHeading}</title>
</head>
<body>
    <main>
        <h1>{$safeCode} — {$safeHeading}</h1>
        <p>{$safeMessage}</p>
        <p><a href="/">Wróć na stronę główną</a></p>
    </main>
</body>
</html>
HTML;
    }
}
