<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Env.php';
require_once dirname(__DIR__, 2) . '/src/AgentResponse.php';
require_once __DIR__ . '/lib/Pkce.php';
require_once __DIR__ . '/lib/HttpClient.php';

Env::load(__DIR__ . '/.env');

/** @var list<string> */
const CUSTOMER_SSO_TARGETS = ['local', 'staging', 'production'];

/** RP start->callback session TTL (portal login window); auth code TTL stays 60s on API. */
const CUSTOMER_SSO_SESSION_TTL_SECONDS = 600;

/**
 * @return list<string>
 */
function customer_sso_targets(): array
{
    return CUSTOMER_SSO_TARGETS;
}

function customer_sso_allow_production(): bool
{
    $raw = Env::get('SSO_ALLOW_PRODUCTION', '0') ?? '0';

    return in_array(strtolower($raw), ['1', 'true', 'yes', 'on'], true);
}

/**
 * @return array{
 *     api_base_url: string,
 *     portal_sso_url: string,
 *     client_id: string,
 *     client_secret: string
 * }
 */
function customer_sso_pack_env_keys(string $target): array
{
    $prefix = strtoupper($target);

    return [
        'api_base_url' => $prefix . '_SYSREF_API_BASE_URL',
        'portal_sso_url' => $prefix . '_CUSTOMER_PORTAL_SSO_URL',
        'client_id' => $prefix . '_SSO_CLIENT_ID',
        'client_secret' => $prefix . '_SSO_CLIENT_SECRET',
    ];
}

function customer_sso_is_valid_target(string $target): bool
{
    return in_array($target, CUSTOMER_SSO_TARGETS, true);
}

function customer_sso_is_pack_configured(string $target): bool
{
    if (! customer_sso_is_valid_target($target)) {
        return false;
    }

    if ('production' === $target && ! customer_sso_allow_production()) {
        return false;
    }

    foreach (customer_sso_pack_env_keys($target) as $envKey) {
        $value = Env::get($envKey);
        if (null === $value || '' === $value) {
            return false;
        }
    }

    return true;
}

/**
 * Fully configured + enabled targets (production omitted unless SSO_ALLOW_PRODUCTION=1).
 *
 * @return list<string>
 */
function customer_sso_configured_targets(): array
{
    $out = [];
    foreach (CUSTOMER_SSO_TARGETS as $target) {
        if (customer_sso_is_pack_configured($target)) {
            $out[] = $target;
        }
    }

    return $out;
}

/**
 * Resolve target from whitelist query, else SYSREF_TARGET (default local).
 *
 * @throws RuntimeException
 */
function customer_sso_resolve_target(?string $fromQuery): string
{
    if (is_string($fromQuery) && '' !== $fromQuery) {
        $target = strtolower($fromQuery);
        if (! customer_sso_is_valid_target($target)) {
            throw new RuntimeException(
                'Invalid target; use local, staging, or production',
            );
        }

        return $target;
    }

    $default = strtolower(Env::get('SYSREF_TARGET', 'local') ?? 'local');
    if (! customer_sso_is_valid_target($default)) {
        throw new RuntimeException(
            'SYSREF_TARGET must be local, staging, or production',
        );
    }

    return $default;
}

/**
 * Ensure start_url carries ?target= for portal tile registration.
 */
function customer_sso_start_url_with_target(string $startUrl, string $target): string
{
    $parts = parse_url($startUrl);
    if (false === $parts || ! isset($parts['scheme'], $parts['host'])) {
        throw new RuntimeException('SSO_START_URL is not a valid URL');
    }

    $query = [];
    if (isset($parts['query']) && '' !== $parts['query']) {
        parse_str($parts['query'], $query);
    }
    $query['target'] = $target;

    $rebuilt = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $rebuilt .= ':' . $parts['port'];
    }
    $rebuilt .= $parts['path'] ?? '';
    $qs = http_build_query($query);
    if ('' !== $qs) {
        $rebuilt .= '?' . $qs;
    }
    if (isset($parts['fragment']) && '' !== $parts['fragment']) {
        $rebuilt .= '#' . $parts['fragment'];
    }

    return $rebuilt;
}

/**
 * @return array{
 *     target: string,
 *     client_id: string,
 *     client_secret: string,
 *     redirect_uri: string,
 *     start_url: string,
 *     api_base_url: string,
 *     portal_sso_url: string,
 *     session_name: string
 * }
 *
 * @throws RuntimeException
 */
function customer_sso_config(?string $target = null): array
{
    static $configs = [];

    $resolved = $target ?? customer_sso_resolve_target(null);
    if (! customer_sso_is_valid_target($resolved)) {
        throw new RuntimeException(
            'Invalid target; use local, staging, or production',
        );
    }

    if (isset($configs[$resolved])) {
        return $configs[$resolved];
    }

    if ('production' === $resolved && ! customer_sso_allow_production()) {
        throw new CustomerSsoConfigException(
            code: 'production_disabled',
            message: 'Production target is disabled; set SSO_ALLOW_PRODUCTION=1',
            target: $resolved,
        );
    }

    $keys = customer_sso_pack_env_keys($resolved);
    $pack = [];
    foreach ($keys as $field => $envKey) {
        $value = Env::get($envKey);
        if (null === $value || '' === $value) {
            throw new CustomerSsoConfigException(
                code: 'config_error',
                message: 'Missing required env key: ' . $envKey,
                target: $resolved,
                missingKey: $envKey,
            );
        }
        $pack[$field] = $value;
    }

    $redirectUri = rtrim(Env::require('SSO_REDIRECT_URI'), '/');
    $startBase = Env::get('SSO_START_URL');
    if (null === $startBase || '' === $startBase) {
        $startBase = customer_sso_sample_url('start.php');
    }
    $startUrl = customer_sso_start_url_with_target($startBase, $resolved);

    $sessionBase = Env::get('SSO_SESSION_NAME', 'sysref_partner_customer_sso')
        ?? 'sysref_partner_customer_sso';

    $configs[$resolved] = [
        'target' => $resolved,
        'client_id' => $pack['client_id'],
        'client_secret' => $pack['client_secret'],
        'redirect_uri' => $redirectUri,
        'start_url' => $startUrl,
        'api_base_url' => rtrim($pack['api_base_url'], '/'),
        'portal_sso_url' => $pack['portal_sso_url'],
        'session_name' => $sessionBase . '_' . $resolved,
    ];

    return $configs[$resolved];
}

function customer_sso_sample_url(string $script): string
{
    $https = (! empty($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'])
        || (isset($_SERVER['SERVER_PORT']) && '443' === (string) $_SERVER['SERVER_PORT']);
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim($dir, '/');

    return $scheme . '://' . $host . $dir . '/' . ltrim($script, '/');
}

function customer_sso_boot_session(string $sessionName): void
{
    if (PHP_SESSION_ACTIVE === session_status()) {
        return;
    }

    session_name($sessionName);
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

/**
 * Emit config failure envelope (includes target / missing_key when known).
 */
function customer_sso_fail_config(string $step, Throwable $e): never
{
    if ($e instanceof CustomerSsoConfigException) {
        $data = ['target' => $e->target];
        if (null !== $e->missingKey) {
            $data['missing_key'] = $e->missingKey;
        }
        AgentResponse::fail(
            step: $step,
            code: $e->errorCode,
            message: $e->getMessage(),
            httpStatus: 500,
            data: $data,
        );
    }

    AgentResponse::fail(
        step: $step,
        code: 'config_error',
        message: $e->getMessage(),
        httpStatus: 500,
    );
}

/**
 * Structured config failure for agent envelopes.
 */
final class CustomerSsoConfigException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly string $target,
        public readonly ?string $missingKey = null,
    ) {
        parent::__construct($message);
    }
}
