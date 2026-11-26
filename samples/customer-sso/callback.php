<?php

declare(strict_types=1);

/**
 * RP redirect_uri entry.
 *
 * Validates state, exchanges code for token, fetches userinfo.
 * Always returns the agent JSON envelope (step: `callback`).
 *
 * data keys on success:
 *   state_ok, token { access_token, token_type, expires_in },
 *   userinfo { sub, email, first_name, last_name, org_id },
 *   raw { token_http_status, userinfo_http_status }
 */

require_once __DIR__ . '/config.php';

$step = 'callback';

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

$code = $_GET['code'] ?? null;
$state = $_GET['state'] ?? null;
$session = $_SESSION['customer_sso'] ?? null;

if (! is_string($code) || '' === $code) {
    AgentResponse::fail(
        step: $step,
        code: 'missing_code',
        message: 'Query key code is required',
        httpStatus: 400,
    );
}

if (! is_string($state) || '' === $state) {
    AgentResponse::fail(
        step: $step,
        code: 'missing_state',
        message: 'Query key state is required',
        httpStatus: 400,
    );
}

if (! is_array($session)
    || ! isset($session['state'], $session['code_verifier'], $session['redirect_uri'])
) {
    AgentResponse::fail(
        step: $step,
        code: 'missing_session',
        message: 'No start session; open start_url first in this browser',
        httpStatus: 400,
    );
}

if (! hash_equals((string) $session['state'], $state)) {
    AgentResponse::fail(
        step: $step,
        code: 'state_mismatch',
        message: 'state does not match RP session',
        httpStatus: 400,
    );
}

$tokenUrl = $cfg['api_base_url'] . '/oauth/customer-sso/token';
$userinfoUrl = $cfg['api_base_url'] . '/oauth/customer-sso/userinfo';

try {
    $tokenRes = HttpClient::request(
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
} catch (Throwable $e) {
    AgentResponse::fail(
        step: $step,
        code: 'token_request_failed',
        message: $e->getMessage(),
        httpStatus: 502,
    );
}

$tokenJson = is_array($tokenRes['json']) ? $tokenRes['json'] : null;
$accessToken = is_array($tokenJson) ? ($tokenJson['access_token'] ?? null) : null;

if (200 !== $tokenRes['status'] || ! is_string($accessToken) || '' === $accessToken) {
    AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'raw' => [
                'token_http_status' => $tokenRes['status'],
                'token_body' => $tokenJson ?? $tokenRes['body'],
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
    $userinfoRes = HttpClient::request(
        method: 'GET',
        url: $userinfoUrl,
        headers: [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $accessToken,
        ],
    );
} catch (Throwable $e) {
    AgentResponse::fail(
        step: $step,
        code: 'userinfo_request_failed',
        message: $e->getMessage(),
        httpStatus: 502,
    );
}

$userinfoJson = is_array($userinfoRes['json']) ? $userinfoRes['json'] : null;
if (200 !== $userinfoRes['status'] || null === $userinfoJson) {
    AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'raw' => [
                'token_http_status' => $tokenRes['status'],
                'userinfo_http_status' => $userinfoRes['status'],
                'userinfo_body' => $userinfoJson ?? $userinfoRes['body'],
            ],
        ],
        error: [
            'code' => 'userinfo_failed',
            'message' => 'Userinfo endpoint refused the bearer token',
        ],
        httpStatus: 400,
    );
}

unset($_SESSION['customer_sso']);

AgentResponse::ok(
    step: $step,
    data: [
        'state_ok' => true,
        'token' => [
            'access_token' => $accessToken,
            'token_type' => $tokenJson['token_type'] ?? 'Bearer',
            'expires_in' => $tokenJson['expires_in'] ?? null,
        ],
        'userinfo' => [
            'sub' => $userinfoJson['sub'] ?? null,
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
