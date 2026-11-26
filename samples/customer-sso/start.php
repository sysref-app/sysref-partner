<?php

declare(strict_types=1);

/**
 * RP start_url entry.
 *
 * - Default (browser): 302 to Customer portal SSO handoff with PKCE + state.
 * - Agent: GET ?format=json or Accept: application/json -> envelope, no redirect.
 *
 * Envelope step: `start`
 * data keys: client_id, redirect_uri, state, code_challenge, code_challenge_method,
 *            portal_sso_url, portal_handoff_url, start_url
 */

require_once __DIR__ . '/config.php';

$step = 'start';

try {
    $cfg = customer_sso_config();
} catch (Throwable $e) {
    AgentResponse::fail(
        step: $step,
        code: 'config_error',
        message: $e->getMessage(),
        httpStatus: 500,
    );
}

customer_sso_boot_session($cfg['session_name']);

$pkce = Pkce::createS256();
$state = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');

$_SESSION['customer_sso'] = [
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

if (AgentResponse::wantsJson()) {
    AgentResponse::ok(step: $step, data: $data);
}

header('Location: ' . $portalHandoffUrl, true, 302);
exit;
