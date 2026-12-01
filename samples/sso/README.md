# Sample: SSO RP

Plain PHP relying party for Sysref SSO (phase 1: Customer login subject). No framework. No Composer.

Doc: `docs/sso.md`

## Layout

| Path | Web-reachable | Role |
| --- | --- | --- |
| `public/start.php` | yes | `start_url`: browser 302 to portal; or JSON when `?format=json` / `Accept: application/json` |
| `public/callback.php` | yes | `redirect_uri`: always JSON envelope after token + userinfo |
| `config.php`, `lib/` | no | include-only |
| `.env` | no | secrets (gitignored) |

Read-only source (dev router only): `/samples/sso/view`.

## Serve as a standalone RP

1. Set the web server DocumentRoot to `samples/sso/public/` (nothing else is reachable). Serve over HTTPS.
2. Copy `.env.example` to `.env` beside `config.php` (outside the docroot), `chmod 600`, fill in values.
3. In admin, register the exact `SSO_REDIRECT_URI` (for example `https://rp.example.com/callback.php`), set `start_url` when using `all_customers`, enable the client.
4. Open `start.php` in a browser. Use the same host for start and callback so the session cookie is sent.

Local try-out:

```sh
cd partner/samples/sso/public
php -S 127.0.0.1:8091
```

Then set `SSO_REDIRECT_URI=http://127.0.0.1:8091/callback.php` and open `http://127.0.0.1:8091/start.php`. (`php -S` is for local use only; never expose it.)

## Security behaviour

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

Error codes: `config_error`, `method_not_allowed`, `missing_code`, `missing_state`, `missing_session`, `state_mismatch`, `session_expired`, `token_request_failed`, `token_exchange_failed`, `userinfo_request_failed`, `userinfo_failed`.
