<?php

declare(strict_types=1);

/**
 * Origin of the current HTTP request.
 *
 * Uses the Host the client called. There is no baked-in default host.
 */
final class RequestUrl
{
    public static function origin(): ?string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (! is_string($host) || ! self::isSafeHost($host)) {
            return null;
        }

        $https = (! empty($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'])
            || (isset($_SERVER['SERVER_PORT']) && '443' === (string) $_SERVER['SERVER_PORT'])
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
                && 'https' === strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']));

        return ($https ? 'https' : 'http') . '://' . $host;
    }

    private static function isSafeHost(string $host): bool
    {
        if ('' === $host || strlen($host) > 255) {
            return false;
        }

        if (1 === preg_match('/^[A-Za-z0-9._-]+(?::[0-9]{1,5})?$/', $host)) {
            return true;
        }

        return 1 === preg_match('/^\[[0-9A-Fa-f:.]+\](?::[0-9]{1,5})?$/', $host);
    }
}
