<?php

declare(strict_types=1);

/**
 * RP start_url entry.
 *
 * - Default (browser): 302 to Customer portal `/sso/authorize` with PKCE + state.
 * - Agent: GET ?format=json or Accept: application/json -> envelope, no redirect.
 * - Client is chosen by ?client={client_id} (registered in admin.php); no param lists clients.
 * - The redirect target comes only from the stored client row (never from other request input).
 * - A fresh session id is issued per start; the PKCE verifier stays server-side.
 *
 * Envelope step: `start`
 * data keys: client_id, redirect_uri, state, code_challenge, code_challenge_method,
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

$clientId = $_GET['client'] ?? null;

if (null === $clientId) {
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

    if (\AgentResponse::wantsJson()) {
        \AgentResponse::fail(
            step: $step,
            code: 'missing_client',
            message: 'Query key client (client_id) is required',
            httpStatus: 400,
        );
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>SSO sample</title>'
        . '<h1>Choose an SSO client to start login</h1>'
        . '<p>Pick your registered app below. That starts the sample SSO flow '
        . '(redirect to the Customer portal with PKCE). Add or remove clients in <a href="admin.php">admin</a>.</p>'
        . '<ul>';
    foreach ($clients as $client) {
        echo '<li><a href="?client=' . rawurlencode((string) $client['client_id']) . '">'
            . htmlspecialchars((string) $client['label'], ENT_QUOTES) . '</a></li>';
    }
    echo '</ul>';
    exit;
}

try {
    if (! is_string($clientId)) {
        throw new \RuntimeException('client must be a string');
    }

    $cfg = sso_config($clientId);
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'client_error',
        message: 'Unknown client or SSO sample is not configured correctly; see server log',
        httpStatus: 404,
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
