# SSO (partner)

Topic id: `sso`  
Sample: `samples/sso/` ([view](/samples/sso/view))

Sysref authenticates the login subject (phase 1: Customer). The third-party app (relying party) always starts login, then receives a short-lived opaque access token and userinfo. Userinfo is not OIDC.

## Roles

| role | who |
| --- | --- |
| `rp` | third-party app (this sample) |
| `portal` | Customer portal |
| `api` | Sysref API |

## Endpoints (API)

Base: the Sysref API prefix, including `/api`. The sample reads `SYSREF_API_BASE_URL_STAGING` or `SYSREF_API_BASE_URL_PRODUCTION` from `.env`.

| step | method | path | auth |
| --- | --- | --- | --- |
| `token` | `POST` | `/oauth/sso/v1/token` | none (body has `client_secret`) |
| `userinfo` | `GET` | `/oauth/sso/v1/userinfo` | `Authorization: Bearer {access_token}` |

Authorize is **not** called by the RP with a browser form-post to the API. The portal calls authorize with the Customer session after login. The RP only:

1. opens / is opened at `start_url`
2. redirects the browser to the portal handoff URL with authorize params
3. receives `code` + `state` on `redirect_uri`
4. exchanges token, then calls userinfo

## Flow

One authorize path. Portal tile only opens `start_url`. The RP must keep `state` and PKCE; the portal must keep `client_id`, `redirect_uri`, `state`, and `code_challenge` across login. `redirect_uri` is always required on authorize.

```mermaid
sequenceDiagram
    participant Admin
    participant API as Sysref API
    participant Portal as Customer portal
    participant RP as Third-party app
    participant Browser

    Admin->>API: CRUD SSO client and enable
    Note over Admin,API: secret shown once on store or rotate

    alt Portal tile all_customers list
        Browser->>Portal: Customer logged in clicks SSO link
        Portal->>API: GET cs/v1/sso-clients with JWT
        API-->>Portal: enabled all_customers rows with start_url
        Portal->>Browser: navigate to start_url
        Note over Portal,Browser: no authorize, no code
        Browser->>RP: GET start_url
        RP->>RP: store state build PKCE
        RP->>Browser: 302 portal /sso/authorize with client_id redirect_uri state code_challenge
    else Direct third-party launch
        RP->>Browser: redirect to portal /sso/authorize with authorize params
    end

    Browser->>Portal: open /sso/authorize with client_id redirect_uri state code_challenge
    Portal->>Portal: login if needed keep params
    Portal->>API: POST authorize JWT and same params
    API->>API: validate client redirect customer PKCE S256 state
    API->>API: store hashed code 60s single use
    API-->>Portal: 200 redirect_url
    Portal->>Browser: navigate to redirect_url with code and state
    Browser->>RP: land on redirect_uri
    RP->>RP: check state matches stored

    RP->>API: POST oauth sso token
    API->>API: verify secret and PKCE mark code used issue opaque token 600s
    API-->>RP: access_token token_type expires_in
    Note over API,RP: reused code returns 400 and revokes prior token

    RP->>API: GET oauth sso userinfo Bearer
    API->>API: recheck client enabled customer not locked or deleted
    API-->>RP: sub email first_name last_name org_id
```

```mermaid
flowchart TD
    A["POST authorize with customer JWT"] --> B{"JWT valid?"}
    B -->|no| B401["401"]
    B -->|yes| C{"client exists and enabled?"}
    C -->|no| C404["404"]
    C -->|yes| E{"redirect_uri present?"}
    E -->|no| E422a["422"]
    E -->|yes| E2{"https or loopback http?"}
    E2 -->|no| E422b["422"]
    E2 -->|yes| E3{"exact match in redirect_uris?"}
    E3 -->|no| E422c["422"]
    E3 -->|yes| F{"customer locked or soft-deleted?"}
    F -->|yes| F403["403"]
    F -->|no| G{"state present and PKCE method S256?"}
    G -->|no| G422["422"]
    G -->|yes| H["hash and store code 60s"]
    H --> I["200 redirect_url with code and state"]

    T["POST token"] --> T1{"secret and PKCE and redirect match?"}
    T1 -->|no| T401["401 or 400"]
    T1 -->|yes| T2{"code unused and not expired?"}
    T2 -->|used| TRev["400 and revoke issued access token"]
    T2 -->|expired or missing| T400["400"]
    T2 -->|ok| TOk["200 opaque access_token expires_in 600"]

    U["GET userinfo Bearer"] --> U1{"token valid?"}
    U1 -->|no| U401["401"]
    U1 -->|yes| U2{"client still enabled and customer ok?"}
    U2 -->|no| U401b["401"]
    U2 -->|yes| UOk["200 sub email names org_id"]
```

## Portal handoff query (RP -> portal)

Redirect the browser to `{CUSTOMER_PORTAL_SSO_URL}` (portal path `/sso/authorize`; example `https://portal.example.com/sso/authorize`) with these query keys (all required):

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

`POST /oauth/sso/v1/token` JSON (or form) fields:

| key | value |
| --- | --- |
| `grant_type` | `authorization_code` |
| `client_id` | same as authorize |
| `client_secret` | plaintext secret (shown once on admin create/rotate) |
| `code` | from callback |
| `code_verifier` | PKCE verifier that matches the challenge |
| `redirect_uri` | exact same string used on authorize |

No refresh token. Reusing a used `code` fails and revokes the access token that code already issued.

## Sample responses

Portal list `GET cs/v1/sso-clients` 200:

```json
{
  "msg": "OK",
  "data": [
    {
      "id": "9f3c2a10-1111-4222-8333-aaaaaaaaaaaa",
      "name": "Partner Academy",
      "icon_url": "https://cdn.example.com/partner-academy.png",
      "org_id": "7b8e1d20-2222-4333-9444-bbbbbbbbbbbb",
      "start_url": "https://partner.example.com/login/sysref"
    }
  ]
}
```

Authorize `POST cs/v1/sso-clients/authorize` 200 (`redirect_uri` required):

Request body:

```json
{
  "client_id": "sr_sso_1a2b3c4d5e6f",
  "redirect_uri": "https://partner.example.com/oauth/callback",
  "state": "xyz789",
  "code_challenge": "E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM",
  "code_challenge_method": "S256"
}
```

Response:

```json
{
  "msg": "OK",
  "data": {
    "redirect_url": "https://partner.example.com/oauth/callback?code=splain_auth_code_60s&state=xyz789"
  }
}
```

Token `POST /oauth/sso/v1/token` 200:

```json
{
  "access_token": "sr_sso_atk_opaque_random",
  "token_type": "Bearer",
  "expires_in": 600
}
```

Token reuse of a used code 400 (and the first access token is revoked):

```json
{
  "msg": "Authorization code already used",
  "errors": {}
}
```

Userinfo `GET /oauth/sso/v1/userinfo` 200:

```json
{
  "sub": "3c4d5e6f-3333-4444-8555-cccccccccccc",
  "email": "buyer@example.com",
  "first_name": "Ada",
  "last_name": "Lovelace",
  "org_id": "7b8e1d20-2222-4333-9444-bbbbbbbbbbbb"
}
```

`org_id` is the SSO client's organisation id, not proof the Customer belongs to that organisation. Phone, address, nric, and buyer-identity ids are not returned.

Admin store `POST ad/v1/sso-clients` 201 (secret once):

```json
{
  "msg": "SSO client created successfully",
  "data": {
    "client": {
      "id": "9f3c2a10-1111-4222-8333-aaaaaaaaaaaa",
      "org_id": "7b8e1d20-2222-4333-9444-bbbbbbbbbbbb",
      "name": "Partner Academy",
      "client_id": "sr_sso_1a2b3c4d5e6f",
      "redirect_uris": [
        "https://partner.example.com/oauth/callback"
      ],
      "start_url": "https://partner.example.com/login/sysref",
      "icon_url": "https://cdn.example.com/partner-academy.png",
      "portal_mode": "sso_only",
      "is_enabled": false
    },
    "client_secret": "plain_secret_shown_once"
  }
}
```

## Admin setup checklist (for the sample)

The sample guide (`samples/sso/README.md`) prints callback and start URLs for the host that is serving it. Do not write a Sysref API host or a portal host into that guide or into PHP. Those hosts belong in `samples/sso/.env`.

1. In `.env`, set `SYSREF_API_BASE_URL_STAGING` and `CUSTOMER_PORTAL_SSO_URL_STAGING`, and/or the `PRODUCTION` pair. Key names are in `.env.example`.
2. In Sysref admin, create the SSO client. Set the redirect URI to this sample's `callback.php`. Set `start_url` to `start.php?env=staging` or `start.php?env=production`. You choose that word. Sysref has not created `client_id` yet, so the start URL cannot contain a client id.
3. Save. Copy `client_id` and the plaintext `client_secret` (shown once). Enable the client when login should work. Portal mode `all_customers` requires the start URL from step 2.
4. In the sample admin, add a row with that same `staging` or `production`, the `client_id`, the secret, and the same callback URL. Leave the API and portal fields blank so the row uses the `.env` pair for that environment.

http redirect URIs are allowed only for a loopback host. Every other redirect URI must be https.

## Not supported

- OIDC discovery / JWKS / `id_token`
- refresh token
- consent screen
- tag-gated portal mode (`tagged`)
- Admin as a login subject
