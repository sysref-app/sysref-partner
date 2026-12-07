<?php

declare(strict_types=1);

/**
 * Stable JSON envelope for agents and sample UIs.
 *
 * Shape:
 * {
 *   "ok": bool,
 *   "step": string,
 *   "data": object|array|null,
 *   "error": { "code": string, "message": string }|null
 * }
 */
final class AgentResponse
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  array{code: string, message: string}|null  $error
     */
    public static function emit(
        bool $ok,
        string $step,
        ?array $data = null,
        ?array $error = null,
        int $httpStatus = 200,
    ): never {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(
            [
                'ok' => $ok,
                'step' => $step,
                'data' => $data,
                'error' => $error,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        );
        exit;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function ok(string $step, array $data, int $httpStatus = 200): never
    {
        self::emit(
            ok: true,
            step: $step,
            data: $data,
            error: null,
            httpStatus: $httpStatus,
        );
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fail(
        string $step,
        string $code,
        string $message,
        int $httpStatus = 400,
        ?array $data = null,
    ): never {
        self::emit(
            ok: false,
            step: $step,
            data: $data,
            error: [
                'code' => $code,
                'message' => $message,
            ],
            httpStatus: $httpStatus,
        );
    }

    public static function wantsJson(): bool
    {
        $format = $_GET['format'] ?? null;
        if (is_string($format) && 'json' === strtolower($format)) {
            return true;
        }

        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (! is_string($accept) || '' === $accept) {
            return false;
        }

        return str_contains(strtolower($accept), 'application/json');
    }
}
