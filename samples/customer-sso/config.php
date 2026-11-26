<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Env.php';
require_once dirname(__DIR__, 2) . '/src/AgentResponse.php';
require_once __DIR__ . '/lib/Pkce.php';
require_once __DIR__ . '/lib/HttpClient.php';

Env::load(__DIR__ . '/.env');

/**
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
function customer_sso_config(): array
{
    static $config = null;
    if (null !== $config) {
        return $config;
    }

    $apiBase = rtrim(Env::require('SYSREF_API_BASE_URL'), '/');
    $redirectUri = Env::require('SSO_REDIRECT_URI');
    $startUrl = Env::get('SSO_START_URL');
    if (null === $startUrl || '' === $startUrl) {
        $startUrl = customer_sso_sample_url('start.php');
    }

    $config = [
        'client_id' => Env::require('SSO_CLIENT_ID'),
        'client_secret' => Env::require('SSO_CLIENT_SECRET'),
        'redirect_uri' => $redirectUri,
        'start_url' => $startUrl,
        'api_base_url' => $apiBase,
        'portal_sso_url' => Env::require('CUSTOMER_PORTAL_SSO_URL'),
        'session_name' => Env::get('SSO_SESSION_NAME', 'sysref_partner_customer_sso')
            ?? 'sysref_partner_customer_sso',
    ];

    return $config;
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
