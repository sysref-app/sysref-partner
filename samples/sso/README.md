# Sample: SSO RP

Plain PHP relying party for Sysref SSO (phase 1: Customer login subject). No framework. No Composer.

Doc: `docs/sso.md` (portal handoff path `/sso/authorize`; set `CUSTOMER_PORTAL_SSO_URL` accordingly).

## Layout

| Path | Web-reachable | Role |
| --- | --- | --- |
| `public/start.php` | yes | `start_url`: browser 302 to portal; or JSON when `?format=json` / `Accept: application/json` |
| `public/callback.php` | yes | `redirect_uri`: always JSON envelope after token + userinfo |
| `public/admin.php` | yes | password-protected add / delete of SSO clients (no edit) |
| `config.php`, `lib/` | no | include-only |
| `storage/sso.sqlite` | no | client registry (created on first use, gitignored) |
| `.env`, `.env.admin` | no | defaults + admin password (gitignored) |

Rendered README + PHP source browser: `/samples/sso/view`  
(README only: `/samples/sso/view/README.md`).

## Sysref admin portal: URLs to register

When you create or update an **SSO client** in the Sysref admin (Services -> SSO Clients), use these sample URLs. Strings must match **exactly** (scheme, host, path, query). No trailing slash. Non-loopback hosts must be `https`.

Replace `{RP_HOST}` with the public origin of this sample docroot (no path). Replace `{client_id}` with the Sysref `client_id` (`sr_sso_...`).

| Sysref field | Value for this sample | Required when |
| --- | --- | --- |
| `redirect_uris[]` | `https://{RP_HOST}/callback.php` | Always (exact match on authorize + token) |
| `start_url` | `https://{RP_HOST}/start.php?client={client_id}` | Portal mode `all_customers` (tile opens this URL) |

Examples:

| Environment | `redirect_uri` | `start_url` |
| --- | --- | --- |
| Local `php -S` | `http://127.0.0.1:8091/callback.php` | `http://127.0.0.1:8091/start.php?client=sr_sso_...` |
| Deployed RP | `https://rp.example.com/callback.php` | `https://rp.example.com/start.php?client=sr_sso_...` |

Also on the Sysref SSO client:

1. Save `client_id` and the plaintext `client_secret` once (create or rotate).
2. Set portal mode (`sso_only` or `all_customers`). `all_customers` needs non-empty `start_url`.
3. Enable the client (`is_enabled`).

Then mirror the same client into this sample's `admin.php` registry (label, `client_id`, `client_secret`, same `redirect_uri`). Optionally set per-client API base / portal SSO URL overrides when this RP talks to staging and production from one host (see below).

### Why `?client=` is on `start_url`

This sample can hold several Sysref clients (for example one staging + one production). `start.php` needs `?client={client_id}` to pick the row. The sample admin list "start" link already includes it. Register that full URL as Sysref `start_url` so a portal tile lands on the correct client.

`redirect_uri` has **no** `client` query key. The callback recovers the client from the RP session started by `start.php`.

### Staging and production on one sample host

Register a separate Sysref SSO client in each environment's admin (different DB / different `client_id` + secret). In this sample's `admin.php`, add one row per env:

| Sample admin field | Staging example | Production example |
| --- | --- | --- |
| Label | Staging | Production |
| `client_id` / secret | From staging Sysref admin | From production Sysref admin |
| `redirect_uri` | Same `https://{RP_HOST}/callback.php` (register that exact string on both Sysref clients) | Same |
| API base URL override | `https://staging.v3api.vilor.com/api` | `https://v3api.vilor.com/api` |
| Portal SSO URL override | `https://staging.v3customer.vilor.com/sso/authorize` | `https://program.vilor.com/sso/authorize` |

Blank API / portal overrides fall back to `.env` `SYSREF_API_BASE_URL` and `CUSTOMER_PORTAL_SSO_URL`.

## Serve as a standalone RP

1. Set the web server DocumentRoot to `samples/sso/public/` (nothing else is reachable). Serve over HTTPS.
2. Copy `.env.example` to `.env` and `.env.admin.example` to `.env.admin` beside `config.php` (outside the docroot), `chmod 600`, fill in values. `SSO_ADMIN_PASSWORD` needs 12+ chars.
3. Open `admin.php`, log in, and add a client: label, `client_id`, `client_secret`, exact `redirect_uri` (same string as Sysref). API base / portal URL are optional per-client overrides of `.env`. There is no edit: delete and re-add. Make `storage/` writable by the web user.
4. In the Sysref admin, register using the table above; enable the client.
5. Open `start.php?client={client_id}` (the admin list has a start link per client). Without `client`, `start.php` lists clients. Use the same host for start and callback so the session cookie is sent.

Local try-out:

```sh
cd partner/samples/sso/public
php -S 127.0.0.1:8091
```

Then add a client with `redirect_uri` `http://127.0.0.1:8091/callback.php` in `http://127.0.0.1:8091/admin.php` and open its start link. (`php -S` is for local use only; never expose it.)

## Security behaviour

- Admin: shared password (`hash_equals`), CSRF token on every POST, failed login delay, secrets never rendered back. client_secret is stored in plaintext in SQLite (it must be sent to the API); keep `storage/` out of the docroot.
- Config: every URL must be https (http only for loopback); no embedded credentials; invalid config returns a generic error and logs detail server-side.
- `start.php`: GET only; redirect target is config-only (no request input, no Host header); new session id, random `state`, PKCE S256; verifier stays in the server session.
- `callback.php`: GET only; `state` format check + constant-time compare; start session is single-use and expires after 10 minutes; session id rotated on success.
- Responses: `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, no framing, `display_errors` off.
- The access token and client secret are never returned. API error bodies are reduced to a short `msg`.
- Token/userinfo calls: TLS verification on, redirects not followed, 15 s timeout.
- Session cookie: `HttpOnly`, `SameSite=Lax`, `Secure` when `SSO_REDIRECT_URI` is https.

Not covered: rate limiting. Put the host behind a proxy/WAF limit if it is public.

## Agent JSON envelope

```json
{
  "ok": true,
  "step": "start|callback",
  "data": {},
  "error": null
}
```

Failure:

```json
{
  "ok": false,
  "step": "callback",
  "data": null,
  "error": {
    "code": "state_mismatch",
    "message": "state does not match RP session"
  }
}
```

### `start` data keys

`client_id`, `redirect_uri`, `state`, `code_challenge`, `code_challenge_method`, `portal_sso_url`, `portal_handoff_url`, `start_url`

### `callback` data keys

`state_ok`, `token.token_type`, `token.expires_in`, `userinfo.sub`, `userinfo.email`, `userinfo.first_name`, `userinfo.last_name`, `userinfo.org_id`, `raw.token_http_status`, `raw.userinfo_http_status`

Failure `data.raw` may add `token_msg` / `userinfo_msg` (API `msg`, max 200 chars).

Error codes: `config_error`, `missing_client`, `client_error`, `method_not_allowed`, `missing_code`, `missing_state`, `missing_session`, `state_mismatch`, `session_expired`, `token_request_failed`, `token_exchange_failed`, `userinfo_request_failed`, `userinfo_failed`.
