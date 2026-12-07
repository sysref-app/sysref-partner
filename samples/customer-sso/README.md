# Sample: Customer SSO RP

Plain PHP relying party for Sysref Customer SSO. No Laravel. No Composer.

Doc: `docs/customer-sso.md`

One deploy can talk to **local**, **staging**, and **production** APIs via atomic env packs. Never mix a pack (API + portal + client id/secret must stay together).

## Entry scripts (HTTP)

| script | role | response |
| --- | --- | --- |
| `start.php` | `start_url` | browser 302 to portal; HTML chooser when no `?target=` and 2+ packs; or JSON when `?format=json` / `Accept: application/json` |
| `callback.php` | `redirect_uri` | always JSON envelope after token + userinfo |

`config.php` and `lib/` are denied by `.htaccess` (include-only).

## Targets

| query / default | pack prefix | notes |
| --- | --- | --- |
| `?target=local` | `LOCAL_` | default via `SYSREF_TARGET=local` |
| `?target=staging` | `STAGING_` | |
| `?target=production` | `PRODUCTION_` | requires `SSO_ALLOW_PRODUCTION=1` |

`callback.php` recovers `target` from the RP session only (never from query). Session cookie name is `{SSO_SESSION_NAME}_{target}` so concurrent tabs across targets do not collide.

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
  "data": { "target": "staging" },
  "error": {
    "code": "state_mismatch",
    "message": "state does not match RP session"
  }
}
```

### `start` data keys

`target`, `client_id`, `redirect_uri`, `state`, `code_challenge`, `code_challenge_method`, `portal_sso_url`, `portal_handoff_url`, `start_url`

### `callback` data keys

`target`, `state_ok`, `token.access_token`, `token.token_type`, `token.expires_in`, `userinfo.sub`, `userinfo.email`, `userinfo.first_name`, `userinfo.last_name`, `userinfo.org_id`, `raw.token_http_status`, `raw.userinfo_http_status`

## Setup

1. Copy `.env.example` to `.env`.
2. Fill each pack you need (`LOCAL_*`, `STAGING_*`, …). Leave unused packs blank.
3. Per Sysref environment: create an SSO client; save `client_id` + plaintext secret once.
4. Register the **same** `SSO_REDIRECT_URI` on every env's client (exact string).
5. Register that env's `start_url` as `.../start.php?target=<env>` (required for portal tiles / `all_customers`).
6. Enable each client. Set `SSO_ALLOW_PRODUCTION=1` only when this host may hold production secrets.
7. Open `start.php` (chooser if multiple packs) or `start.php?target=staging`.

## Apache notes

Serve this tree so `start.php` / `callback.php` are reachable. Root and `src/` / `storage/` / `lib/` `.htaccess` deny direct access to secrets and helpers.
