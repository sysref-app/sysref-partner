# Customer SSO (partner)

Topic id: `customer-sso`  
Sample: `samples/customer-sso/`  
Platform contract (hosts): `docs/shared/customer-sso.md`

Sysref authenticates the Customer. The third-party app (relying party) always starts login, then receives a short-lived opaque access token and userinfo. Userinfo is not OIDC.

## Roles

| role | who |
| --- | --- |
| `rp` | third-party app (this sample) |
| `portal` | Customer portal SPA |
| `api` | Sysref API |

## Multi-target sample

One sample deploy can call **local**, **staging**, or **production** without editing `.env` between runs.

| concern | rule |
| --- | --- |
| Credentials | Atomic pack per target: `{TARGET}_SYSREF_API_BASE_URL`, `{TARGET}_CUSTOMER_PORTAL_SSO_URL`, `{TARGET}_SSO_CLIENT_ID`, `{TARGET}_SSO_CLIENT_SECRET` |
| Selection | `start.php?target=local\|staging\|production`, else `SYSREF_TARGET` (default `local`) |
| Session | Cookie `{SSO_SESSION_NAME}_{target}`; callback reads `target` from session only |
| Production | Refused unless `SSO_ALLOW_PRODUCTION=1` |
| Shared URLs | One `SSO_REDIRECT_URI` registered on every env's SSO client; each client's `start_url` includes `?target=<env>` |

Example hosts (fill into packs; do not commit secrets):

| target | API base (include `/api`) | portal SSO page |
| --- | --- | --- |
| staging | `https://staging.v3api.vilor.com/api` | `https://staging.v3customer.vilor.com/sso` |
| production | `https://v3api.vilor.com/api` | `https://program.vilor.com/sso` |

## Endpoints (API)

Base: pack `{TARGET}_SYSREF_API_BASE_URL` (example `https://staging.v3api.vilor.com/api`).

| step | method | path | auth |
| --- | --- | --- | --- |
| `token` | `POST` | `/oauth/customer-sso/token` | none (body has `client_secret`) |
| `userinfo` | `GET` | `/oauth/customer-sso/userinfo` | `Authorization: Bearer {access_token}` |

Authorize is **not** called by the RP with a browser form-post to the API. The portal calls authorize with the Customer JWT after login. The RP only:

1. opens / is opened at `start_url` (with `?target=` for the intended env)
2. redirects the browser to that env's portal handoff URL with authorize params
3. receives `code` + `state` on `redirect_uri`
4. exchanges token, then calls userinfo on that env's API

## Portal handoff query (RP -> portal)

Redirect the browser to the pack's portal SSO URL with these query keys (all required):

| key | value |
| --- | --- |
| `client_id` | SSO client public id (`sr_sso_...`) for that env |
| `redirect_uri` | exact match to one registered redirect URI |
| `state` | opaque CSRF value stored by RP |
| `code_challenge` | PKCE S256 challenge |
| `code_challenge_method` | always `S256` |

Portal must keep those params across login/register, then call authorize and navigate to the returned `redirect_url`.

## Callback query (portal -> RP)

Landing on `redirect_uri`:

| key | value |
| --- | --- |
| `code` | one-time authorization code (TTL 60s) |
| `state` | must equal RP-stored `state` |

Do not pass `target` on the callback query; the RP recovers it from the start session.

## Token request body

`POST /oauth/customer-sso/token` JSON (or form) fields:

| key | value |
| --- | --- |
| `grant_type` | `authorization_code` |
| `client_id` | same as authorize |
| `client_secret` | plaintext secret (shown once on admin create/rotate) |
| `code` | from callback |
| `code_verifier` | PKCE verifier that matches the challenge |
| `redirect_uri` | exact same string used on authorize |

### Token success shape

```json
{
  "access_token": "sr_sso_atk_...",
  "token_type": "Bearer",
  "expires_in": 600
}
```

No refresh token. Reusing a used `code` fails and revokes the access token that code already issued.

## Userinfo success shape

```json
{
  "sub": "<customer_uuid>",
  "email": "<normalised_email>",
  "first_name": "...",
  "last_name": "...",
  "org_id": "<sso_client_org_uuid>"
}
```

`org_id` is the SSO client's org, not proof the Customer belongs to that org. Omit phone, address, nric, buyer-identity ids.

## Admin setup checklist (for the sample)

For **each** Sysref environment you will use:

1. Create SSO client; save `client_id` and plaintext `client_secret` once.
2. Set `redirect_uris` to include the shared sample callback URL (exact string = `SSO_REDIRECT_URI`).
3. Set `start_url` to `https://<sample-host>/.../start.php?target=<env>` when using portal mode `all_customers`.
4. Enable the client (`is_enabled`).
5. Copy that env's values into the matching pack in `samples/customer-sso/.env`.

Keep `SSO_ALLOW_PRODUCTION=0` on any shared/demo host unless production secrets are intentional.

Loopback `http://127.0.0.1` / `http://localhost` redirect URIs are allowed; non-loopback must be `https`.

## Out of scope (phase 1)

- OIDC discovery / JWKS / `id_token`
- refresh token
- consent screen
- tag-gated portal mode (`tagged`)
