<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Env.php';
require_once dirname(__DIR__, 2) . '/src/AgentResponse.php';
require_once __DIR__ . '/lib/Pkce.php';
require_once __DIR__ . '/lib/HttpClient.php';
require_once __DIR__ . '/lib/ClientStore.php';

// Never echo PHP errors or stack traces to a browser; details go to error_log.
ini_set('display_errors', '0');

\Env::load(__DIR__ . '/.env');
\Env::load(__DIR__ . '/.env.admin');

/**
 * Returns the shared SQLite client registry (created on first use).
 */
function sso_store(): \ClientStore
{
    static $store = null;
    if (null === $store) {
        $store = new \ClientStore(__DIR__ . '/storage/sso.sqlite');
    }

    return $store;
}

/**
 * Returns the PHP session cookie name for the start/callback flow.
 */
function sso_session_name(): string
{
    $sessionName = \Env::get('SSO_SESSION_NAME', 'sysref_partner_sso') ?? 'sysref_partner_sso';
    if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $sessionName)) {
        throw new \RuntimeException('SSO_SESSION_NAME must be 1-64 chars of A-Z a-z 0-9 _');
    }

    return $sessionName;
}

/**
 * Derives the sibling start.php URL of a redirect_uri (never the Host header).
 */
function sso_start_url(string $redirectUri): string
{
    return (string) preg_replace('#/[^/]*$#', '/start.php', (string) strtok($redirectUri, '?'));
}

/**
 * Loads and validates the settings of one registered SSO client.
 *
 * - Client row (client_id, secret, redirect_uri) comes from SQLite; manage it in admin.php.
 * - api_base_url / portal_sso_url use the client override, else the env default.
 * - Every URL must be https, except http on a loopback host (local dev).
 *
 * @return array{
 *     client_id: string,
 *     client_secret: string,
 *     redirect_uri: string,
 *     start_url: string,
 *     api_base_url: string,
 *     portal_sso_url: string,
 *     session_name: string
 * }
 */
function sso_config(string $clientId): array
{
    $row = sso_store()->findByClientId($clientId);
    if (null === $row) {
        throw new \RuntimeException('Unknown client_id');
    }

    $apiBase = $row['api_base_url'] ?? \Env::require('SYSREF_API_BASE_URL');
    $portalUrl = $row['portal_sso_url'] ?? \Env::require('CUSTOMER_PORTAL_SSO_URL');
    $redirectUri = sso_assert_url('redirect_uri', (string) $row['redirect_uri']);

    return [
        'client_id' => (string) $row['client_id'],
        'client_secret' => (string) $row['client_secret'],
        'redirect_uri' => $redirectUri,
        'start_url' => sso_start_url($redirectUri),
        'api_base_url' => rtrim(sso_assert_url('api_base_url', (string) $apiBase), '/'),
        'portal_sso_url' => sso_assert_url('portal_sso_url', (string) $portalUrl),
        'session_name' => sso_session_name(),
    ];
}

/**
 * Returns the URL unchanged when it is https (or http on loopback) without
 * embedded credentials or a fragment; otherwise throws.
 */
function sso_assert_url(string $key, string $url): string
{
    $parts = parse_url($url);
    $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
    $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
    $isLoopback = in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);

    $isValid = is_array($parts)
        && '' !== $host
        && ! isset($parts['user'])
        && ! isset($parts['pass'])
        && ! isset($parts['fragment'])
        && ('https' === $scheme || ('http' === $scheme && $isLoopback));

    if (! $isValid) {
        throw new \RuntimeException($key . ' must be an https URL (http only for loopback)');
    }

    return $url;
}

/**
 * Sends hardening headers for the JSON/redirect entry scripts.
 *
 * - no-store: callback output carries user data and must not be cached
 * - no-referrer: the one-time code in the callback URL must not leak to other sites
 */
function sso_send_security_headers(): void
{
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
}

/**
 * Logs the detail server-side and exits with a generic JSON error so
 * URLs, env key names, and exception text never reach the browser.
 */
function sso_fail_hidden(
    string $step,
    string $code,
    string $message,
    int $httpStatus,
    \Throwable $e,
): never {
    error_log('[partner-sso] ' . $step . ' ' . $code . ': ' . $e->getMessage());

    \AgentResponse::fail(
        step: $step,
        code: $code,
        message: $message,
        httpStatus: $httpStatus,
    );
}

function sso_boot_session(string $sessionName, bool $isSecureCookie = true): void
{
    if (PHP_SESSION_ACTIVE === session_status()) {
        return;
    }

    session_name($sessionName);
    session_start([
        'cookie_httponly' => true,
        'cookie_secure' => $isSecureCookie,
        // Lax keeps the cookie on the top-level GET navigation from the portal.
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
        'use_only_cookies' => true,
        'use_trans_sid' => false,
    ]);
}

/**
 * Returns the API error `msg` (capped at 200 chars) so testers see why a call
 * was refused without echoing a full upstream body.
 *
 * @param  array<string, mixed>|null  $json
 */
function sso_api_msg(?array $json): ?string
{
    $msg = $json['msg'] ?? null;

    return is_string($msg) ? substr($msg, 0, 200) : null;
}
