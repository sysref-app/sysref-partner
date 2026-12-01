<?php

declare(strict_types=1);

final class HttpClient
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|null  $jsonBody
     * @return array{status: int, body: string, json: mixed}
     */
    public static function request(
        string $method,
        string $url,
        array $headers = [],
        ?array $jsonBody = null,
    ): array {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $opts = [
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headerLines),
                'ignore_errors' => true,
                'timeout' => 15,
                // Never follow redirects: they could forward the secret or bearer elsewhere.
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ];

        if (null !== $jsonBody) {
            $opts['http']['content'] = json_encode(
                $jsonBody,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );
            if (! self::hasHeader($headers, 'Content-Type')) {
                $opts['http']['header'] .= "\r\nContent-Type: application/json";
            }
        }

        $raw = file_get_contents($url, false, stream_context_create($opts));
        if (false === $raw) {
            throw new \RuntimeException('HTTP request failed: ' . strtok($url, '?'));
        }

        $status = 0;
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : ($http_response_header ?? null);
        if (is_array($responseHeaders)
            && isset($responseHeaders[0])
            && preg_match('/\s(\d{3})\s/', (string) $responseHeaders[0], $m)
        ) {
            $status = (int) $m[1];
        }

        $json = json_decode($raw, true);

        return [
            'status' => $status,
            'body' => $raw,
            'json' => $json,
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function hasHeader(array $headers, string $name): bool
    {
        foreach ($headers as $key => $_value) {
            if (0 === strcasecmp($key, $name)) {
                return true;
            }
        }

        return false;
    }
}
