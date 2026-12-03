<?php

declare(strict_types=1);

/**
 * RP redirect_uri entry.
 *
 * - Validates code/state shape, session freshness (10 min), and state (constant-time).
 * - Burns the start session as soon as state matches, so a replayed callback fails.
 * - Exchanges code for token, fetches userinfo, then rotates the session id.
 * - Never returns the access token or the client secret.
 * - Always returns the agent JSON envelope (step: `callback`).
 *
 * data keys on success:
 *   state_ok, token { token_type, expires_in },
 *   userinfo { sub, subject_type, email, first_name, last_name, org_id },
 *   raw { token_http_status, userinfo_http_status }
 */

require_once dirname(__DIR__) . '/config.php';

const SSO_SESSION_TTL_SECONDS = 600;

$step = 'callback';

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

try {
    $cfg = sso_config();
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'config_error',
        message: 'SSO sample is not configured correctly; see server log',
        httpStatus: 500,
        e: $e,
    );
}

sso_boot_session($cfg['session_name'], $cfg['cookie_secure']);

$code = $_GET['code'] ?? null;
$state = $_GET['state'] ?? null;
$session = $_SESSION['sso'] ?? null;

if (! is_string($code) || '' === $code || strlen($code) > 512) {
    \AgentResponse::fail(
        step: $step,
        code: 'missing_code',
        message: 'Query key code is required',
        httpStatus: 400,
    );
}

if (! is_string($state) || ! preg_match('/^[A-Za-z0-9_-]{1,128}$/', $state)) {
    \AgentResponse::fail(
        step: $step,
        code: 'missing_state',
        message: 'Query key state is required',
        httpStatus: 400,
    );
}

if (! is_array($session)
    || ! isset($session['state'], $session['code_verifier'], $session['redirect_uri'], $session['created_at'])
) {
    \AgentResponse::fail(
        step: $step,
        code: 'missing_session',
        message: 'No start session; open start_url first in this browser',
        httpStatus: 400,
    );
}

if (! hash_equals((string) $session['state'], $state)) {
    \AgentResponse::fail(
        step: $step,
        code: 'state_mismatch',
        message: 'state does not match RP session',
        httpStatus: 400,
    );
}

// One-shot: state matched, so this start session cannot be reused.
unset($_SESSION['sso']);

if (time() - (int) $session['created_at'] > SSO_SESSION_TTL_SECONDS) {
    \AgentResponse::fail(
        step: $step,
        code: 'session_expired',
        message: 'Start session expired; open start_url again',
        httpStatus: 400,
    );
}

$tokenUrl = $cfg['api_base_url'] . '/oauth/sso/token';
$userinfoUrl = $cfg['api_base_url'] . '/oauth/sso/userinfo';

try {
    $tokenRes = \HttpClient::request(
        method: 'POST',
        url: $tokenUrl,
        headers: [
            'Accept' => 'application/json',
        ],
        jsonBody: [
            'grant_type' => 'authorization_code',
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'code' => $code,
            'code_verifier' => $session['code_verifier'],
            'redirect_uri' => $session['redirect_uri'],
        ],
    );
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'token_request_failed',
        message: 'Could not reach the token endpoint',
        httpStatus: 502,
        e: $e,
    );
}

$tokenJson = is_array($tokenRes['json']) ? $tokenRes['json'] : null;
$accessToken = is_array($tokenJson) ? ($tokenJson['access_token'] ?? null) : null;

if (200 !== $tokenRes['status'] || ! is_string($accessToken) || '' === $accessToken) {
    \AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'raw' => [
                'token_http_status' => $tokenRes['status'],
                'token_msg' => sso_api_msg($tokenJson),
            ],
        ],
        error: [
            'code' => 'token_exchange_failed',
            'message' => 'Token endpoint refused the code exchange',
        ],
        httpStatus: 400,
    );
}

try {
    $userinfoRes = \HttpClient::request(
        method: 'GET',
        url: $userinfoUrl,
        headers: [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $accessToken,
        ],
    );
} catch (\Throwable $e) {
    sso_fail_hidden(
        step: $step,
        code: 'userinfo_request_failed',
        message: 'Could not reach the userinfo endpoint',
        httpStatus: 502,
        e: $e,
    );
}

$userinfoJson = is_array($userinfoRes['json']) ? $userinfoRes['json'] : null;
if (200 !== $userinfoRes['status'] || null === $userinfoJson) {
    \AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'raw' => [
                'token_http_status' => $tokenRes['status'],
                'userinfo_http_status' => $userinfoRes['status'],
                'userinfo_msg' => sso_api_msg($userinfoJson),
            ],
        ],
        error: [
            'code' => 'userinfo_failed',
            'message' => 'Userinfo endpoint refused the bearer token',
        ],
        httpStatus: 400,
    );
}

$userinfoSubjectType = $userinfoJson['subject_type'] ?? null;
if (! is_string($userinfoSubjectType) || $userinfoSubjectType !== $cfg['subject']) {
    \AgentResponse::fail(
        step: $step,
        code: 'subject_mismatch',
        message: 'userinfo subject_type does not match this RP configuration',
        httpStatus: 400,
    );
}

session_regenerate_id(true);

\AgentResponse::ok(
    step: $step,
    data: [
        'state_ok' => true,
        'token' => [
            'token_type' => $tokenJson['token_type'] ?? 'Bearer',
            'expires_in' => $tokenJson['expires_in'] ?? null,
        ],
        'userinfo' => [
            'sub' => $userinfoJson['sub'] ?? null,
            'subject_type' => $userinfoSubjectType,
            'email' => $userinfoJson['email'] ?? null,
            'first_name' => $userinfoJson['first_name'] ?? null,
            'last_name' => $userinfoJson['last_name'] ?? null,
            'org_id' => $userinfoJson['org_id'] ?? null,
        ],
        'raw' => [
            'token_http_status' => $tokenRes['status'],
            'userinfo_http_status' => $userinfoRes['status'],
        ],
    ],
);
