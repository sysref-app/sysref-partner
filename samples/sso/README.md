# Sample: SSO relying party

Plain PHP sample of a Sysref relying party (phase 1: Customer login). No framework. No Composer.

This page is that relying party. When it is served, `{RP_BASE}` below is the host you are on now, so the register URLs match this site. The Sysref API host and the customer portal host are not written in this file or in PHP. They live in `.env` on the server (gitignored). See `.env.example` for the key names.

Partner contract: `docs/sso.md`. The portal handoff path is `/sso/authorize`.

## Setup

Do these in order. Sysref creates `client_id` and `client_secret` only when you save the SSO client, so those values cannot be part of the URLs you type on that form.

### 1. Configure this server

1. Point the site document root at `samples/sso/public/`. On the partner docs host the same scripts are under `/samples/sso/` (`start.php`, `callback.php`, `admin.php`).
2. Copy `.env.example` to `.env` and `.env.admin.example` to `.env.admin`, next to `config.php`, outside the document root. `chmod 600`.
3. In `.env`, set the pair for each environment you will call:
   - Staging: `SYSREF_API_BASE_URL_STAGING`, `CUSTOMER_PORTAL_SSO_URL_STAGING`
   - Production: `SYSREF_API_BASE_URL_PRODUCTION`, `CUSTOMER_PORTAL_SSO_URL_PRODUCTION`
4. The API value is the Sysref API prefix and includes `/api`. The portal value is the customer portal `/sso/authorize` URL. Use https. http is accepted only for a loopback host.
5. Set `SSO_ADMIN_PASSWORD` in `.env.admin` to 12 characters or more.
6. Make `storage/` writable by the web user.

To try it with PHP's built-in server, set the document root to `public/` and open `/` on the host that process is serving. This page then shows that host.

### 2. Create the client in Sysref admin

Open **Services → SSO Clients** and create a client.

Choose `staging` or `production` first. That word goes in the start URL. You do not have a client id yet.

| Sysref field | Value on this host |
| --- | --- |
| Redirect URI | `{RP_BASE}/callback.php` |
| Start URL | `{RP_BASE}/start.php?env=staging` or `{RP_BASE}/start.php?env=production` |

Copy the strings exactly: scheme, host, path, and query. No trailing slash.

Set portal mode to `sso_only`, or to `all_customers` when the portal should list this client. `all_customers` requires the start URL above. Turn the client on when you want login to work.

Save. Copy `client_id` and the plaintext `client_secret`. The secret is shown once.

The callback URL has no `env` query. `start.php` stores the client in the browser session, and `callback.php` reads that session.

This host holds one staging client and one production client. They share the callback URL. The start URLs differ by `env`. Use the `.env` pair that matches the word you chose.

### 3. Add the same environment here

Open `{RP_BASE}/admin.php`, log in, and add one row.

| Field | What to enter |
| --- | --- |
| Label | A name you will recognize |
| Environment | The same `staging` or `production` you put on the Sysref start URL |
| `client_id` and `client_secret` | The values Sysref showed after save |
| `redirect_uri` | `{RP_BASE}/callback.php` (the form fills this host) |
| API base and portal URL | Leave blank. The row then uses the `.env` pair for its environment. Fill a field only when this row must call a different host than `.env`. |

The start link on the new row is the start URL you registered.

Rows saved before this `env` field existed have no environment. `start.php` cannot select them. Delete each one and add it again with `staging` or `production`. In Sysref, change that client's start URL to the matching `?env=` URL above. A start URL that contains `client=` cannot be filled in at create time, because the client id does not exist yet.

### 4. Log in

Open the start link from sample admin, or:

| Environment | URL |
| --- | --- |
| Staging | `{RP_BASE}/start.php?env=staging` |
| Production | `{RP_BASE}/start.php?env=production` |

`{RP_BASE}/start.php` with no query lists the environments that have a row.

## Pages on this host

| Page | URL |
| --- | --- |
| This guide | `{RP_BASE}/` |
| Start | `{RP_BASE}/start.php?env=staging` or `?env=production` |
| Callback | `{RP_BASE}/callback.php` |
| Sample admin | `{RP_BASE}/admin.php` |

## Layout

| Path | Web-reachable | Role |
| --- | --- | --- |
| `public/index.php` | yes | This guide (rendered) |
| `public/start.php` | yes | PKCE + portal handoff |
| `public/callback.php` | yes | token + userinfo JSON envelope |
| `public/admin.php` | yes | password-protected client registry |
| `config.php`, `lib/` | no | include-only |
| `storage/sso.sqlite` | no | client registry (gitignored) |
| `.env`, `.env.admin` | no | API and portal hosts, admin password (gitignored) |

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

`start` data: `env`, `client_id`, `redirect_uri`, `state`, `code_challenge`, `code_challenge_method`, `portal_sso_url`, `portal_handoff_url`, `start_url`

`callback` data: `state_ok`, `token.token_type`, `token.expires_in`, `userinfo.*`, `raw.token_http_status`, `raw.userinfo_http_status`

`GET start.php` without `env` returns `missing_env` for JSON. Pass `env=staging` or `env=production`.
