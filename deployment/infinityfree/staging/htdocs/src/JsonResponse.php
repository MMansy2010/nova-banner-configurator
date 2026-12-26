<?php
/**
 * NOVA Banner Configurator - JSON HTTP Response Helper
 */

declare(strict_types=1);

final class JsonResponse
{
    /**
     * Sends a JSON response and terminates execution.
     *
     * @param array<string, mixed> $payload
     */
    public static function send(array $payload, int $statusCode = 200): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Sends a standardized JSON error response.
     *
     * @param array<string, string> $errors
     */
    public static function error(string $message, int $statusCode = 400, array $errors = []): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        self::send($payload, $statusCode);
    }

    /**
     * Enforces an expected HTTP request method, returning 405 if mismatched.
     */
    public static function requireMethod(string $expectedMethod): void
    {
        $actualMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
        $expected = strtoupper($expectedMethod);

        if ($actualMethod !== $expected) {
            if (!headers_sent()) {
                header('Allow: ' . $expected);
            }
            self::error('Method not allowed.', 405);
        }
    }

    /**
     * Reads and decodes a JSON request body.
     *
     * @return array<string, mixed>
     */
    public static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            self::error('Request body must not be empty.', 400);
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            self::error('Malformed JSON request body.', 400);
        }

        return $decoded;
    }
}
