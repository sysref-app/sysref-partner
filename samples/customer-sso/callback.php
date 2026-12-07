<?php

declare(strict_types=1);

/**
 * RP redirect_uri entry.
 *
 * Validates state, exchanges code for token, fetches userinfo.
 * Always returns the agent JSON envelope (step: `callback`).
 * Target is recovered from the RP session only (never from query).
 *
 * data keys on success:
 *   target, state_ok, token { access_token, token_type, expires_in },
 *   userinfo { sub, email, first_name, last_name, org_id },
 *   raw { token_http_status, userinfo_http_status }
 */

require_once __DIR__ . '/config.php';

$step = 'callback';

$code = $_GET['code'] ?? null;
$state = $_GET['state'] ?? null;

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

$session = customer_sso_find_start_session($state);
if (null === $session) {
    AgentResponse::fail(
        step: $step,
        code: 'missing_session',
        message: 'No start session; open start_url first in this browser',
        httpStatus: 400,
    );
}

$target = $session['target'];
$createdAt = $session['created_at'];

if (time() - $createdAt > CUSTOMER_SSO_SESSION_TTL_SECONDS) {
    AgentResponse::fail(
        step: $step,
        code: 'session_expired',
        message: 'Start session expired; open start_url again',
        httpStatus: 400,
        data: ['target' => $target],
    );
}

try {
    $cfg = customer_sso_config($target);
} catch (Throwable $e) {
    customer_sso_fail_config($step, $e);
}

if (! hash_equals($cfg['client_id'], (string) $session['client_id'])) {
    AgentResponse::fail(
        step: $step,
        code: 'client_id_drift',
        message: 'SSO client_id changed since start; open start_url again',
        httpStatus: 400,
        data: ['target' => $target],
    );
}

customer_sso_boot_session($cfg['session_name']);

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
        data: ['target' => $target],
    );
}

$tokenJson = is_array($tokenRes['json']) ? $tokenRes['json'] : null;
$accessToken = is_array($tokenJson) ? ($tokenJson['access_token'] ?? null) : null;

if (200 !== $tokenRes['status'] || ! is_string($accessToken) || '' === $accessToken) {
    AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'target' => $target,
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
        data: ['target' => $target],
    );
}

$userinfoJson = is_array($userinfoRes['json']) ? $userinfoRes['json'] : null;
if (200 !== $userinfoRes['status'] || null === $userinfoJson) {
    AgentResponse::emit(
        ok: false,
        step: $step,
        data: [
            'target' => $target,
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
        'target' => $target,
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

/**
 * Locate the start session whose stored state matches the callback state.
 *
 * Walks per-target cookie names so concurrent tabs do not bind the wrong pack.
 *
 * @return array{
 *     target: string,
 *     state: string,
 *     code_verifier: string,
 *     redirect_uri: string,
 *     client_id: string,
 *     created_at: int
 * }|null
 */
function customer_sso_find_start_session(string $expectedState): ?array
{
    $sessionBase = Env::get('SSO_SESSION_NAME', 'sysref_partner_customer_sso')
        ?? 'sysref_partner_customer_sso';

    foreach (customer_sso_targets() as $target) {
        if ('production' === $target && ! customer_sso_allow_production()) {
            continue;
        }

        $cookieName = $sessionBase . '_' . $target;
        if (! isset($_COOKIE[$cookieName])) {
            continue;
        }

        if (PHP_SESSION_ACTIVE === session_status()) {
            session_write_close();
        }

        session_name($cookieName);
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
        ]);

        $raw = $_SESSION['customer_sso'] ?? null;
        if (! is_array($raw)
            || ! isset(
                $raw['target'],
                $raw['state'],
                $raw['code_verifier'],
                $raw['redirect_uri'],
                $raw['client_id'],
                $raw['created_at'],
            )
            || ! is_string($raw['target'])
            || ! is_string($raw['state'])
            || ! is_string($raw['code_verifier'])
            || ! is_string($raw['redirect_uri'])
            || ! is_string($raw['client_id'])
            || ! hash_equals($raw['state'], $expectedState)
        ) {
            session_write_close();
            continue;
        }

        return [
            'target' => $raw['target'],
            'state' => $raw['state'],
            'code_verifier' => $raw['code_verifier'],
            'redirect_uri' => $raw['redirect_uri'],
            'client_id' => $raw['client_id'],
            'created_at' => (int) $raw['created_at'],
        ];
    }

    return null;
}
