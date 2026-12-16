<?php

declare(strict_types=1);

namespace PharmaFlow\Api;

/**
 * Sends REST API responses: JSON in UTF-8, never cached, and the shared error shape
 * {"error": {"code": "...", "message": "..."}} (INTEGRATION_SPEC section 4.3, ADR-019).
 */
final class JsonResponse
{
    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers extra headers, e.g. ['Allow' => 'GET']
     */
    public static function send(int $status, array $body, array $headers = []): void
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            foreach ($headers as $name => $value) {
                header("$name: $value");
            }
        }
        echo $json;
    }

    /** @param array<string, string> $headers */
    public static function error(int $status, string $code, string $message, array $headers = []): void
    {
        self::send($status, ['error' => ['code' => $code, 'message' => $message]], $headers);
    }
}
