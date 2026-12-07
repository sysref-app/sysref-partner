<?php

declare(strict_types=1);

/**
 * RP start_url entry.
 *
 * - Default (browser): 302 to Customer portal SSO handoff with PKCE + state.
 * - No ?target= and 2+ packs configured (browser): HTML chooser.
 * - Agent: GET ?format=json or Accept: application/json -> envelope, no redirect.
 *
 * Envelope step: `start`
 * data keys: target, client_id, redirect_uri, state, code_challenge,
 *            code_challenge_method, portal_sso_url, portal_handoff_url, start_url
 */

require_once __DIR__ . '/config.php';

$step = 'start';

$queryTarget = $_GET['target'] ?? null;
$queryTarget = is_string($queryTarget) ? $queryTarget : null;
$hasExplicitTarget = is_string($queryTarget) && '' !== $queryTarget;

if (! $hasExplicitTarget && ! AgentResponse::wantsJson()) {
    $configured = customer_sso_configured_targets();
    if (count($configured) > 1) {
        customer_sso_render_target_chooser($configured);
    }
    if (1 === count($configured)) {
        $queryTarget = $configured[0];
        $hasExplicitTarget = true;
    }
}

try {
    $target = customer_sso_resolve_target($hasExplicitTarget ? $queryTarget : null);
    $cfg = customer_sso_config($target);
} catch (Throwable $e) {
    customer_sso_fail_config($step, $e);
}

customer_sso_boot_session($cfg['session_name']);

$pkce = Pkce::createS256();
$state = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');

$_SESSION['customer_sso'] = [
    'target' => $cfg['target'],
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
    'target' => $cfg['target'],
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

/**
 * @param  list<string>  $targets
 */
function customer_sso_render_target_chooser(array $targets): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    $script = htmlspecialchars(
        basename($_SERVER['SCRIPT_NAME'] ?? 'start.php'),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8',
    );
    echo "<!DOCTYPE html>\n<html lang=\"en\"><head><meta charset=\"utf-8\">";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Customer SSO sample - choose target</title>';
    echo '<style>body{font-family:system-ui,sans-serif;margin:2rem;line-height:1.4}';
    echo 'a{display:inline-block;margin:0.5rem 0.5rem 0 0;padding:0.6rem 1rem;';
    echo 'border:1px solid #333;text-decoration:none;color:#111}</style></head><body>';
    echo '<h1>Customer SSO sample</h1>';
    echo '<p>Choose which Sysref API environment to use.</p><p>';
    foreach ($targets as $target) {
        $label = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $href = htmlspecialchars(
            $script . '?target=' . rawurlencode($target),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        echo '<a href="' . $href . '">' . $label . '</a>';
    }
    echo '</p></body></html>';
    exit;
}
