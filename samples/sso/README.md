# Sample: SSO RP

Plain PHP relying party for Sysref SSO (phase 1: Customer login subject). No framework. No Composer.

This page is served from the sample RP docroot. Register URLs below use **this host** as the RP (ready to copy into Sysref admin).

Partner contract: see partner `docs/sso.md` (portal handoff path `/sso/authorize`).

## Sysref admin: register these URLs

Create or update the **SSO client** in Sysref admin (Services -> SSO Clients). Strings must match **exactly** (scheme, host, path, query). No trailing slash.

Replace `{client_id}` with the Sysref `client_id` (`sr_sso_...`).

| Sysref field | Value on this host | Required when |
| --- | --- | --- |
| `redirect_uris[]` | `{RP_BASE}/callback.php` | Always |
| `start_url` | `{RP_BASE}/start.php?client={client_id}` | Portal mode `all_customers` |

Also on the Sysref SSO client:

1. Save `client_id` and the plaintext `client_secret` once (create or rotate).
2. Set portal mode (`sso_only` or `all_customers`). `all_customers` needs non-empty `start_url`.
3. Enable the client (`is_enabled`).

Then open this sample's `admin.php`, add the same `client_id`, secret, and exact `redirect_uri`. Optional per-client API base / portal SSO URL overrides (staging vs production) are below.

### Why `?client=` is on `start_url`

This sample can hold several Sysref clients (for example staging + production). `start.php` needs `?client={client_id}` to pick the row. Register that full URL as Sysref `start_url`.

`redirect_uri` has **no** `client` query key. The callback recovers the client from the RP session.

### Staging and production on this host

Register a separate Sysref SSO client per environment. In this sample `admin.php`, add one row per env. Use the **same** `redirect_uri` (`{RP_BASE}/callback.php`) on both Sysref clients.

| Sample admin field | Staging example | Production example |
| --- | --- | --- |
| Label | Staging | Production |
| `client_id` / secret | From staging Sysref admin | From production Sysref admin |
| `redirect_uri` | `{RP_BASE}/callback.php` | Same |
| API base URL override | `https://staging.v3api.vilor.com/api` | `https://v3api.vilor.com/api` |
| Portal SSO URL override | `https://staging.v3customer.vilor.com/sso/authorize` | `https://program.vilor.com/sso/authorize` |

Blank API / portal overrides fall back to `.env` `SYSREF_API_BASE_URL` and `CUSTOMER_PORTAL_SSO_URL`.

## Entry URLs on this host

| Role | URL |
| --- | --- |
| This README | `{RP_BASE}/` |
| `start_url` / start | `{RP_BASE}/start.php` |
| `redirect_uri` / callback | `{RP_BASE}/callback.php` |
| Sample admin | `{RP_BASE}/admin.php` |

## Setup

1. Point the web server DocumentRoot at `samples/sso/public/` (nothing else reachable). Serve over HTTPS in non-loopback deploys.
2. Copy `.env.example` to `.env` and `.env.admin.example` to `.env.admin` beside `config.php` (outside this docroot), `chmod 600`. `SSO_ADMIN_PASSWORD` needs 12+ chars.
3. Make `storage/` writable by the web user.
4. Open `{RP_BASE}/admin.php`, log in, add the client (same `redirect_uri` as Sysref).
5. Open `{RP_BASE}/start.php?client={client_id}` (or the start link in admin).

Local try-out:

```sh
cd partner/samples/sso/public
php -S 127.0.0.1:8091
```

Then open `http://127.0.0.1:8091/` for this README.

## Layout

| Path | Web-reachable | Role |
| --- | --- | --- |
| `public/index.php` | yes | This README (rendered) |
| `public/start.php` | yes | PKCE + portal handoff |
| `public/callback.php` | yes | token + userinfo JSON envelope |
| `public/admin.php` | yes | password-protected client registry |
| `config.php`, `lib/` | no | include-only |
| `storage/sso.sqlite` | no | client registry (gitignored) |
| `.env`, `.env.admin` | no | defaults + admin password (gitignored) |

## Security behaviour

- Admin: shared password (`hash_equals`), CSRF on every POST, failed login delay; secrets never rendered back. `client_secret` is plaintext in SQLite (required for token); keep `storage/` out of the docroot.
- Config: every URL must be https (http only for loopback); invalid config returns a generic error and logs detail server-side.
- `start.php` / `callback.php`: GET only; session single-use; 10 minute start TTL; access token and client secret never returned in the envelope.

## Agent JSON envelope

```json
{
  "ok": true,
  "step": "start|callback",
  "data": {},
  "error": null
}
```

`start` data: `client_id`, `redirect_uri`, `state`, `code_challenge`, `code_challenge_method`, `portal_sso_url`, `portal_handoff_url`, `start_url`

`callback` data: `state_ok`, `token.token_type`, `token.expires_in`, `userinfo.*`, `raw.token_http_status`, `raw.userinfo_http_status`
