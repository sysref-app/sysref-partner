<?php

declare(strict_types=1);

/**
 * RP start_url entry.
 *
 * - Default (browser): 302 to Customer portal `/sso/authorize` with PKCE + state.
 * - Agent: GET ?format=json or Accept: application/json -> envelope, no redirect.
 * - Client is chosen by ?env=staging or ?env=production (the word saved in admin.php).
 * - No env lists those rows. client_id is not in the URL: Sysref creates it only after save.
 * - The redirect target comes only from the stored client row (never from other request input).
 * - A fresh session id is issued per start; the PKCE verifier stays server-side.
 *
 * Envelope step: `start`
 * data keys: env, client_id, redirect_uri, state, code_challenge, code_challenge_method,
 *            portal_sso_url, portal_handoff_url, start_url
 */

require_once dirname(__DIR__) . '/config.php';

$step = 'start';

sso_send_security_headers();

if ('GET' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET')) {
    header('Allow: GET');
    \AgentResponse::fail(
        step: $step,
        code: 'method_not_allowed',
        message: 'Use GET',
        httpStatus: 405,
    );
}

$envParam = $_GET['env'] ?? null;

if (! is_string($envParam) || '' === trim($envParam)) {
    if (\AgentResponse::wantsJson()) {
        \AgentResponse::fail(
            step: $step,
            code: 'missing_env',
            message: 'Query key env is required (staging or production)',
            httpStatus: 400,
        );
    }

    try {
        $clients = sso_store()->all();
    } catch (\Throwable $e) {
        sso_fail_hidden(
            step: $step,
            code: 'config_error',
            message: 'SSO sample is not configured correctly; see server log',
            httpStatus: 500,
            e: $e,
        );
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>SSO sample</title>'
        . '<h1>Choose staging or production</h1><ul>';
    $listed = 0;
    foreach ($clients as $client) {
        $env = strtolower(trim((string) ($client['env'] ?? '')));
        if (! in_array($env, sso_envs(), true)) {
            continue;
        }
        $listed++;
        echo '<li><a href="?env=' . rawurlencode($env) . '">'
            . htmlspecialchars($env . ' — ' . (string) $client['label'], ENT_QUOTES)
            . '</a></li>';
    }
    echo '</ul>';
    if (0 === $listed) {
        echo '<p>No environment is registered yet. Add staging or production in admin.php.</p>';
    }
    exit;
}

try {
    $env = sso_normalize_env($envParam);
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'invalid_env',
        message: 'Query key env must be staging or production',
        httpStatus: 400,
        e: $e,
    );
}

try {
    $row = sso_store()->findByEnv($env);
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'config_error',
        message: 'SSO sample is not configured correctly; see server log',
        httpStatus: 500,
        e: $e,
    );
}

if (null === $row) {
    \AgentResponse::fail(
        step: $step,
        code: 'unknown_env',
        message: 'No sample client is registered for this env. Add it in admin.php.',
        httpStatus: 404,
    );
}

try {
    $cfg = sso_config((string) $row['client_id']);
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'config_error',
        message: 'SSO sample is not configured correctly; see server log',
        httpStatus: 500,
        e: $e,
    );
}

sso_boot_session($cfg['session_name']);
session_regenerate_id(true);

$pkce = \Pkce::createS256();
$state = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');

$_SESSION['sso'] = [
    'state' => $state,
    'code_verifier' => $pkce['verifier'],
    'redirect_uri' => $cfg['redirect_uri'],
    'client_id' => $cfg['client_id'],
    'created_at' => time(),
];

$query = [
    'client_id' => $cfg['client_id'],
    'redirect_uri' => $cfg['redirect_uri'],
    'state' => $state,
    'code_challenge' => $pkce['challenge'],
    'code_challenge_method' => $pkce['method'],
];

$portalHandoffUrl = $cfg['portal_sso_url']
    . (str_contains($cfg['portal_sso_url'], '?') ? '&' : '?')
    . http_build_query($query);

$data = [
    'env' => $cfg['env'],
    'client_id' => $cfg['client_id'],
    'redirect_uri' => $cfg['redirect_uri'],
    'state' => $state,
    'code_challenge' => $pkce['challenge'],
    'code_challenge_method' => $pkce['method'],
    'portal_sso_url' => $cfg['portal_sso_url'],
    'portal_handoff_url' => $portalHandoffUrl,
    'start_url' => $cfg['start_url'],
];

if (\AgentResponse::wantsJson()) {
    \AgentResponse::ok(step: $step, data: $data);
}

header('Location: ' . $portalHandoffUrl, true, 302);
exit;
