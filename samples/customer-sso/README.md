# Sample: Customer SSO RP

Plain PHP relying party for Sysref Customer SSO. No framework. No Composer.

Doc: `docs/customer-sso.md`

## Entry scripts (HTTP)

| script | role | response |
| --- | --- | --- |
| `start.php` | `start_url` | browser 302 to portal; or JSON when `?format=json` / `Accept: application/json` |
| `callback.php` | `redirect_uri` | always JSON envelope after token + userinfo |

`config.php` and `lib/` are denied by `.htaccess` (include-only). Read-only source: `/samples/customer-sso/view`.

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

`state_ok`, `token.access_token`, `token.token_type`, `token.expires_in`, `userinfo.sub`, `userinfo.email`, `userinfo.first_name`, `userinfo.last_name`, `userinfo.org_id`, `raw.token_http_status`, `raw.userinfo_http_status`

## Setup

1. Copy `.env.example` to `.env` and fill SSO client values from admin.
2. Register exact `SSO_REDIRECT_URI` (and `SSO_START_URL` when using `all_customers`) on the SSO client.
3. Enable the client.
4. Open `start.php` in a browser (same host as callback so the session cookie sticks).

## Apache notes

Serve this tree so `start.php` / `callback.php` are reachable. Root and `src/` / `storage/` / `lib/` `.htaccess` deny direct access to secrets and helpers.
