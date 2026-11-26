# Customer SSO (partner)

Topic id: `customer-sso`  
Sample: `samples/customer-sso/` ([view](/samples/customer-sso/view))

Sysref authenticates the Customer. The third-party app (relying party) always starts login, then receives a short-lived opaque access token and userinfo. Userinfo is not OIDC.

## Roles

| role | who |
| --- | --- |
| `rp` | third-party app (this sample) |
| `portal` | Customer portal |
| `api` | Sysref API |

## Endpoints (API)

Base: `{SYSREF_API_BASE_URL}` (example `https://api.example.com/api`).

| step | method | path | auth |
| --- | --- | --- | --- |
| `token` | `POST` | `/oauth/customer-sso/token` | none (body has `client_secret`) |
| `userinfo` | `GET` | `/oauth/customer-sso/userinfo` | `Authorization: Bearer {access_token}` |

Authorize is **not** called by the RP with a browser form-post to the API. The portal calls authorize with the Customer session after login. The RP only:

1. opens / is opened at `start_url`
2. redirects the browser to the portal handoff URL with authorize params
3. receives `code` + `state` on `redirect_uri`
4. exchanges token, then calls userinfo

## Portal handoff query (RP -> portal)

Redirect the browser to `{CUSTOMER_PORTAL_SSO_URL}` with these query keys (all required):

| key | value |
| --- | --- |
| `client_id` | SSO client public id (`sr_sso_...`) |
| `redirect_uri` | exact match to one registered redirect URI |
| `state` | opaque CSRF value stored by RP |
| `code_challenge` | PKCE S256 challenge |
| `code_challenge_method` | always `S256` |

The portal keeps those params across login/register, then completes authorize and navigates to the returned `redirect_url`.

## Callback query (portal -> RP)

Landing on `redirect_uri`:

| key | value |
| --- | --- |
| `code` | one-time authorization code (TTL 60s) |
| `state` | must equal RP-stored `state` |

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

`org_id` is the SSO client's organisation id, not proof the Customer belongs to that organisation. Phone, address, nric, and buyer-identity ids are not returned.

## Admin setup checklist (for the sample)

1. Create SSO client; save `client_id` and plaintext `client_secret` once.
2. Set `redirect_uris` to include the sample callback URL (exact string).
3. Set `start_url` to the sample start URL when using portal mode `all_customers`.
4. Enable the client (`is_enabled`).
5. Copy values into `samples/customer-sso/.env` from `.env.example`.

Loopback `http://127.0.0.1` / `http://localhost` redirect URIs are allowed; non-loopback must be `https`.

## Not supported

- OIDC discovery / JWKS / `id_token`
- refresh token
- consent screen
- tag-gated portal mode (`tagged`)
