# Sample: SSO RP (Customer and Admin subjects)

Plain PHP relying party for Sysref SSO. Supports **Customer** and **Admin** login subjects via one combined sample. No framework. No Composer.

Doc: `docs/sso.md`

## Why one sample (combine vs split)

Sysref ties each SSO client row to exactly one `subject_type` (`customer` or `admin`). A third party typically runs one RP per client. This sample uses `SSO_SUBJECT` in `.env` to pick the portal handoff URL and to validate userinfo. PKCE, state, callback, token, and session handling are identical for both subjects; only the portal URL and eligibility rules differ. A split sample would duplicate the same hardened RP code with no security benefit. If you operate **two** clients (one Customer, one Admin), deploy two copies with different `.env` files, or two virtual hosts sharing the same `public/` tree.

## Prerequisites

1. Sysref API reachable from the RP host (`SYSREF_API_BASE_URL`).
2. Customer portal and/or Admin portal reachable from the user's browser (handoff URLs).
3. HTTPS on production redirect and portal URLs (http on loopback only for local dev).
4. Admin access to register an SSO client (`sso_client_crud`), with `subject_type` chosen at create (immutable after).
5. Web server with DocumentRoot = `samples/sso/public/` only; `.env` beside `config.php`, outside the docroot, mode `600`.

## Configuration (`.env`)

Copy `.env.example` to `.env` and fill every required key. `SSO_SUBJECT` must match the client's `subject_type` in admin.

| Key | Required | Description |
| --- | --- | --- |
| `SSO_SUBJECT` | no (default `customer`) | `customer` or `admin`; must match SSO client `subject_type` |
| `SYSREF_API_BASE_URL` | yes | API base including `/api` |
| `CUSTOMER_PORTAL_SSO_URL` | yes when `SSO_SUBJECT=customer` | Customer portal SSO handoff page |
| `ADMIN_PORTAL_SSO_URL` | yes when `SSO_SUBJECT=admin` | Admin portal SSO handoff page |
| `SSO_CLIENT_ID` | yes | Public client id (`sr_sso_...`) |
| `SSO_CLIENT_SECRET` | yes | Plaintext secret (shown once on create/rotate) |
| `SSO_REDIRECT_URI` | yes | Exact registered callback URL |
| `SSO_START_URL` | no | Defaults to `start.php` beside redirect URI |
| `SSO_SESSION_NAME` | no | PHP session cookie name |

Session cookie `Secure` flag is **derived** from `SSO_REDIRECT_URI`: `true` when the redirect URI scheme is `https`, otherwise `false` (loopback http). There is no `SSO_COOKIE_SECURE` env key.

## Register the SSO client (admin)

1. Create SSO client with **`subject_type`** = `customer` or `admin` (cannot change later).
2. Add **exact** `redirect_uris` entry matching `SSO_REDIRECT_URI`.
3. For **customer** clients with portal tile: set `portal_mode` `all_customers`, set **https** `start_url` to your `start.php` URL.
4. For **admin** clients: `portal_mode` cannot be `all_customers`; `start_url` is optional (direct launch only).
5. Enable the client; copy **client secret once** into `.env`.

## Step-by-step: Customer subject (`SSO_SUBJECT=customer`)

1. Admin: create client with `subject_type=customer`, redirect URI, optional `start_url` + `all_customers` if using the portal list.
2. `.env`: `SSO_SUBJECT=customer`, `CUSTOMER_PORTAL_SSO_URL`, API + client credentials, `SSO_REDIRECT_URI`.
3. Browser: open `start.php` (or portal tile -> `start_url`).
4. RP redirects to Customer portal with `client_id`, `redirect_uri`, `state`, PKCE challenge.
5. Customer logs in; portal calls authorize; browser lands on `callback.php` with `code` + `state`.
6. RP exchanges code, fetches userinfo; JSON envelope includes `userinfo.subject_type` = `customer`.

**Expected `callback` success (agent JSON):** `ok: true`, `step: callback`, `data.state_ok: true`, `data.token`, `data.userinfo.sub`, `data.userinfo.subject_type: "customer"`, `data.userinfo.email`, names, `org_id`.

**Expected `start` JSON** (`?format=json`): includes `subject: "customer"`, `portal_handoff_url` pointing at Customer portal.

## Step-by-step: Admin subject (`SSO_SUBJECT=admin`)

1. Admin: create client with `subject_type=admin`, redirect URI (no `all_customers` tile).
2. `.env`: `SSO_SUBJECT=admin`, `ADMIN_PORTAL_SSO_URL`, API + client credentials, `SSO_REDIRECT_URI`.
3. Browser: open `start.php` (direct link or bookmark; not customer portal list).
4. RP redirects to Admin portal with the same authorize query keys.
5. Admin logs in; Admin portal completes authorize; callback same as Customer.
6. Userinfo returns the same claim keys as Customer with `subject_type: "admin"`. Admin eligibility (status, role in client org) is enforced by the API before claims are returned; those fields are not in the payload.

**Expected outputs:** same envelope shape; `userinfo.subject_type` must be `"admin"`. If API returns another subject, RP fails with `subject_mismatch`.

## Identify users in your app

Key local accounts by **`(subject_type, sub)`**, never by **`email` alone**. Customer emails may be self-registered and are not globally unique across subject types. `sub` is the Customer id or Admin id for that subject.

## Layout

| Path | Web-reachable | Role |
| --- | --- | --- |
| `public/start.php` | yes | `start_url`: browser 302 to portal; or JSON when `?format=json` / `Accept: application/json` |
| `public/callback.php` | yes | `redirect_uri`: always JSON envelope after token + userinfo |
| `config.php`, `lib/` | no | include-only |
| `.env` | no | secrets (gitignored) |

Read-only source (dev router only): `/samples/sso/view`.

## Serve as a standalone RP

1. Set the web server DocumentRoot to `samples/sso/public/` (nothing else is reachable). Serve over HTTPS in production.
2. Copy `.env.example` to `.env` beside `config.php` (outside the docroot), `chmod 600`, fill in values.
3. Register the exact `SSO_REDIRECT_URI` in admin; enable the client.
4. Open `start.php` in a browser. Use the same host for start and callback so the session cookie is sent.

Local try-out:

```sh
cd partner/samples/sso/public
php -S 127.0.0.1:8091
```

Then set `SSO_REDIRECT_URI=http://127.0.0.1:8091/callback.php` and open `http://127.0.0.1:8091/start.php`. (`php -S` is for local use only; never expose it.)

## Security behaviour

- Config: every URL must be https (http only for loopback); valid `SSO_SUBJECT`; no embedded credentials; invalid config returns a generic error and logs detail server-side.
- `start.php`: GET only; redirect target is config-only (no request input, no Host header); new session id, random `state`, PKCE S256; verifier stays in the server session.
- `callback.php`: GET only; `state` format check + constant-time compare; start session is single-use and expires after 10 minutes; **`subject_mismatch`** when `userinfo.subject_type` differs from `SSO_SUBJECT`; session id rotated on success.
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

`subject`, `client_id`, `redirect_uri`, `state`, `code_challenge`, `code_challenge_method`, `portal_sso_url`, `portal_handoff_url`, `start_url`

### `callback` data keys

`state_ok`, `token.token_type`, `token.expires_in`, `userinfo.sub`, `userinfo.subject_type`, `userinfo.email`, `userinfo.first_name`, `userinfo.last_name`, `userinfo.org_id`, `raw.token_http_status`, `raw.userinfo_http_status`

Failure `data.raw` may add `token_msg` / `userinfo_msg` (API `msg`, max 200 chars).

Error codes: `config_error`, `method_not_allowed`, `missing_code`, `missing_state`, `missing_session`, `state_mismatch`, `session_expired`, `subject_mismatch`, `token_request_failed`, `token_exchange_failed`, `userinfo_request_failed`, `userinfo_failed`.