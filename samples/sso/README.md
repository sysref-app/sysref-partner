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

Read-only source (dev router only): `/samples/sso/view`.

## Serve as a standalone RP

1. Set the web server DocumentRoot to `samples/sso/public/` (nothing else is reachable). Serve over HTTPS.
2. Copy `.env.example` to `.env` and `.env.admin.example` to `.env.admin` beside `config.php` (outside the docroot), `chmod 600`, fill in values. `SSO_ADMIN_PASSWORD` needs 12+ chars.
3. Open `admin.php`, log in, and add a client: label, `client_id`, `client_secret`, exact `redirect_uri` (for example `https://rp.example.com/callback.php`); API base / portal URL are optional per-client overrides of `.env`. There is no edit: delete and re-add. Make `storage/` writable by the web user.
4. In the Sysref admin, register the same `redirect_uri`, set `start_url` when using `all_customers`, enable the client.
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
