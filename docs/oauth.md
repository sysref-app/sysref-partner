# OAuth (machine client)

Topic id: `oauth`

A third-party service calls Sysref as itself. There is no browser login and no user. Sysref checks a client id and secret, then returns a short-lived opaque access token. External reads then run as the admin who created that client, inside that client's organisation.

This is not [SSO](./sso.md). SSO logs a Customer in. OAuth does not.

## Roles

| role | who |
| --- | --- |
| `client` | OAuth client registered in Sysref admin |
| `creator` | admin who created that client; external reads use this admin's org access |
| `app` | third-party service that holds the secret and calls the API (for example n8n) |
| `api` | Sysref API |

## Hosts

Paths below are on the Sysref API prefix and include `/api`.

| environment | API base |
| --- | --- |
| staging | `https://staging.v3api.vilor.com/api` |
| production | `https://v3api.vilor.com/api` |

Admin page: **Services → OAuth Clients** (`/services/oauth-clients`). Staging: `https://staging.v3admin.vilor.com/services/oauth-clients`.

## Endpoints (API)

| step | method | path | auth |
| --- | --- | --- | --- |
| `token` | `POST` | `/oauth/v1/token` | `Authorization: Basic` of `client_id:client_secret` |
| list events | `GET` | `/ext/v1/events` | `Authorization: Bearer {access_token}` and scope `event_r` |
| show event | `GET` | `/ext/v1/events/{id}` | same |
| list orders | `GET` | `/ext/v1/orders` | Bearer and scope `order_r` |
| show order | `GET` | `/ext/v1/orders/{id}` | same |
| list leads | `GET` | `/ext/v1/leads` | Bearer and scope `lead_r` |
| show lead | `GET` | `/ext/v1/leads/{leadId}` | same |

`{id}` and `{leadId}` are UUIDs. A non-UUID returns 404 `Invalid UUID format`.

Token issuance is limited to 10 requests per minute per IP. External reads share a separate bucket of 60 requests per minute per IP. Over the limit returns 429.

## Scopes

Send `scope` as a space-separated string. Omit it to receive every scope stored on the client. Unknown names are dropped. Names the client does not have are dropped. If nothing remains, the token call returns 400.

A token keeps the scopes it was issued with. Editing the client later does not change tokens that already exist. Disable the client, or revoke its tokens, to stop those calls.

| scope | routes that accept it | creator must also have |
| --- | --- | --- |
| `event_r` | event list and show | `event_r`, and only events that admin can open |
| `order_r` | order list and show | `order_r`, and only orders on events that admin can open |
| `lead_r` | lead list and show | `buyer_r` (not `lead_r`); every lead in the client org |
| `buyer_u` | none | can be stored on the client; no external route reads it |
| `lead_u` | none | can be stored on the client; no external route reads it |

The token scope and the creator privilege are both required. Scope is checked first.

## Flow

```mermaid
sequenceDiagram
    participant Admin
    participant API as Sysref API
    participant App as External service

    Admin->>API: POST ad/v1/oauth-clients name and scopes
    Note over Admin,API: client is enabled and the secret is shown once
    API-->>Admin: client_id and client_secret

    App->>API: POST oauth/v1/token Basic and grant_type client_credentials
    API->>API: verify secret, client enabled, scopes, max 3 active tokens
    API-->>App: access_token token_type expires_in scope

    App->>API: GET ext/v1/orders Bearer
    API->>API: token valid, scope order_r, act as creator in client org
    API-->>App: one page, newest first
```

```mermaid
flowchart TD
    T["POST /oauth/v1/token"] --> T1{"Basic client_id:client_secret?"}
    T1 -->|no| T401a["401 missing Basic"]
    T1 -->|yes| T2{"grant_type client_credentials?"}
    T2 -->|no| T400a["400 unsupported grant_type"]
    T2 -->|yes| T3{"client and secret match?"}
    T3 -->|no| T401b["401 invalid client credentials"]
    T3 -->|yes| T4{"client enabled?"}
    T4 -->|no| T401c["401 client is disabled"]
    T4 -->|yes| T5{"at least one allowed scope?"}
    T5 -->|no| T400b["400 invalid scope"]
    T5 -->|yes| T6["revoke oldest active tokens above 3"]
    T6 --> TOk["200 access_token expires_in 3600"]

    R["GET /ext/v1/... Bearer"] --> R1{"token valid and client enabled?"}
    R1 -->|no| R401["401"]
    R1 -->|yes| R2{"token has the route scope?"}
    R2 -->|no| R403a["403 insufficient scope"]
    R2 -->|yes| R3{"creator still in the org?"}
    R3 -->|no| R403b["403 creator has no access"]
    R3 -->|yes| R4{"creator still has the read privilege?"}
    R4 -->|no| R403c["403 unauthorised"]
    R4 -->|yes| R5{"row in org and visible to creator?"}
    R5 -->|list| RList["200 page; other rows omitted"]
    R5 -->|show missing| R404["404"]
    R5 -->|show ok| ROk["200 data"]
```

## Token request

`POST /oauth/v1/token`

Header (required):

| header | value |
| --- | --- |
| `Authorization` | `Basic` plus base64 of `client_id:client_secret` |
| `Content-Type` | `application/json` or `application/x-www-form-urlencoded` |

Body:

| key | value |
| --- | --- |
| `grant_type` | `client_credentials` |
| `scope` | optional; space-separated; omit for every scope on the client |

`client_id` and `client_secret` in the body are ignored. A body without the Basic header returns 401.

No refresh token. Ask for a new access token when the old one expires or a call returns 401. A client keeps at most 3 active tokens (not expired, not revoked). Issuing another returns 200 and revokes the oldest active token.

Default `expires_in` is 3600 seconds (`OAUTH_TOKEN_TTL`).

`client_id` looks like `sr_ci_` plus 32 hex characters. `access_token` looks like `sr_at_` plus 64 hex characters. The secret is 64 hex characters, shown once on create and on rotate.

## External reads

Send `Authorization: Bearer {access_token}`.

Each call uses the client creator:

- Creator removed from the org, or soft-deleted: 403 `OAuth client creator has no access to this org`.
- Creator role is Guest: 403 `Unauthorised`.
- Creator lost the privilege in the table above: 403 `Unauthorised`. The token can still be valid.
- Disabled client, revoked token, or expired token: 401 `Invalid or expired token`.
- Missing bearer: 401 `Unauthenticated`.
- Token lacks the route scope: 403 `Insufficient scope`.

Rows are limited to the client org. Events and orders are also limited to what that creator can open in admin (the same event access). A show of a row outside that set returns 404 `No result for Event` or `No result for Order`. Leads are every lead in the org when the creator has `buyer_r`; another org's lead returns 404 `No result for Lead`.

List routes accept:

| query | value |
| --- | --- |
| `page` | page number, starting at 1 |
| `per_page` | integer 1–100; default 15; anything else is 422 |

Order is `created_at` descending. The body is one Laravel page. Records are in `data`, next to `current_page`, `last_page`, `per_page`, `total`, and `next_page_url` (`null` on the last page). The page also includes `first_page_url`, `last_page_url`, `prev_page_url`, `from`, `to`, `path`, and `links`.

Show returns the same fields as the list, wrapped as `{ "data": { ... } }`.

Money fields on an order are integer cents.

### Event fields

`id`, `org_id`, `market_id`, `name`, `slug`, `summary`, `is_active`, `visibility_id`, `has_e_invoice`, `is_revision_enabled`, `published_at`, `published_end_at`, `created_at`, `updated_at`.

Tickets, venues, and copy are not returned.

### Order fields

`id`, `org_id`, `market_id`, `order_num`, `status_id`, `currency_code`, `total_cents_af_tax`, `total_cents_b4_tax`, `owed_cents`, `order_date`, `full_payment_date`, `full_payment_due_at`, `ads_source`, `created_at`, `updated_at`.

Buyer, line items, payments, remarks, and UTM data are not returned.

### Lead fields

| field | json |
| --- | --- |
| `id`, `org_id` | uuid |
| `market_id`, `event_id`, `sales_rep_id` | uuid or null |
| `lead_status_id` | integer or null: `1` New, `2` Contacted, `3` Converted, `4` Lost, `5` Unqualified, `6` Qualified, `7` Follow-up |
| `first_name` | string |
| `last_name` | string or null |
| `email` | string or null, stored in lower case |
| `phone` | digits or null. Every non-digit is removed on save, including a leading `+`. The stored value is not E.164 |
| `ads_source` | string or null |
| `created_at`, `updated_at` | timestamps |

`buyer_identity_id`, form id, remarks, and IP are not returned.

## Sample responses

Token `POST /oauth/v1/token` 200:

```json
{
  "access_token": "sr_at_opaque_hex",
  "token_type": "Bearer",
  "expires_in": 3600,
  "scope": "order_r event_r"
}
```

Token 401 when the Basic header is missing or not `client_id:client_secret`:

```json
{
  "data": null,
  "message": "Missing or invalid Authorization header. Use Basic auth with client_id:client_secret."
}
```

Token 401 when the id or secret does not match a client:

```json
{
  "data": null,
  "message": "Invalid client credentials"
}
```

Token 401 when the client is disabled:

```json
{
  "data": null,
  "message": "Client is disabled"
}
```

Token 400 for any `grant_type` other than `client_credentials`:

```json
{
  "data": null,
  "message": "Unsupported grant_type. Only client_credentials is supported."
}
```

Token 400 when the requested scope matches nothing on the client:

```json
{
  "data": null,
  "message": "Invalid scope. The requested scope does not match any scope granted to this client."
}
```

List `GET /ext/v1/orders` 200 (one page; events and leads use the same page keys):

```json
{
  "current_page": 1,
  "data": [],
  "last_page": 3,
  "per_page": 15,
  "total": 40,
  "next_page_url": "https://staging.v3api.vilor.com/api/ext/v1/orders?page=2"
}
```

Show event `GET /ext/v1/events/{id}` 200:

```json
{
  "data": {
    "id": "019bb0e2-787c-723d-b92d-3f01f752d73b",
    "org_id": "0191356e-1dff-73af-a4f8-b8a6a26f5a87",
    "market_id": "01966066-0758-7204-b884-9b50cf3aef3b",
    "name": "Preview workshop",
    "slug": "preview-workshop",
    "summary": null,
    "is_active": true,
    "visibility_id": 10,
    "has_e_invoice": false,
    "is_revision_enabled": false,
    "published_at": "2026-01-11 16:00:00+00",
    "published_end_at": "2026-07-31 16:00:00+00",
    "created_at": "2026-01-12T06:26:30.000000Z",
    "updated_at": "2026-01-22T02:35:26.000000Z"
  }
}
```

Show order `GET /ext/v1/orders/{id}` 200:

```json
{
  "data": {
    "id": "01a2343f-070c-7058-a241-7ba1637a5c6a",
    "org_id": "0191356e-1dff-73af-a4f8-b8a6a26f5a87",
    "market_id": "01966066-0758-7204-b884-9b50cf3aef3b",
    "order_num": "SO-EX-26010001",
    "status_id": 99,
    "currency_code": "MYR",
    "total_cents_af_tax": 864000,
    "total_cents_b4_tax": 800000,
    "owed_cents": 764000,
    "order_date": "2026-12-02 00:54:35+00",
    "full_payment_date": null,
    "full_payment_due_at": "2026-12-05 15:59:59+00",
    "ads_source": null,
    "created_at": "2026-12-02T00:54:35.000000Z",
    "updated_at": "2026-12-02T00:54:47.000000Z"
  }
}
```

Show lead `GET /ext/v1/leads/{leadId}` 200:

```json
{
  "data": {
    "id": "019cc101-1111-7222-8333-aaaaaaaaaaaa",
    "org_id": "0191356e-1dff-73af-a4f8-b8a6a26f5a87",
    "market_id": "01966066-0758-7204-b884-9b50cf3aef3b",
    "event_id": "019bb0e2-787c-723d-b92d-3f01f752d73b",
    "lead_status_id": 1,
    "sales_rep_id": "019aa001-2222-7333-8444-bbbbbbbbbbbb",
    "first_name": "Ada",
    "last_name": "Lovelace",
    "email": "ada@example.com",
    "phone": "60123456789",
    "ads_source": null,
    "created_at": "2026-12-02T01:00:00.000000Z",
    "updated_at": "2026-12-02T01:00:00.000000Z"
  }
}
```

Admin store `POST /api/ad/v1/oauth-clients` 201 (admin JWT, privilege `oauth_client_crud`). The client is created enabled. `client_secret` is returned only here and on rotate:

```json
{
  "data": {
    "client": {
      "id": "9f3c2a10-1111-4222-8333-aaaaaaaaaaaa",
      "org_id": "7b8e1d20-2222-4333-9444-bbbbbbbbbbbb",
      "name": "n8n orders",
      "client_id": "sr_ci_1a2b3c4d5e6f7890abcdef1234567890",
      "scopes": ["order_r", "event_r"],
      "rate_limit_per_minute": 60,
      "is_enabled": true,
      "created_by": "3c4d5e6f-3333-4444-8555-cccccccccccc"
    },
    "client_secret": "plain_secret_shown_once"
  },
  "message": "OAuth client created successfully"
}
```

`rate_limit_per_minute` is stored (default 60). The external limiter above does not read it.

Rotate `POST /api/ad/v1/oauth-clients/{id}/rotate-secret` returns a new `client_secret` the same way. Body `revoke_tokens: true` also revokes active tokens. The admin screen does not rotate; it creates, edits (`name`, `scopes`, `is_enabled`), and deletes.

Revoke `POST /api/ad/v1/oauth-clients/{id}/revoke-tokens` returns `message` `Revoked {n} active token(s)`.

## n8n setup

### 1. Register the client

On **Services → OAuth Clients**, create a client. Set the name and only the scopes this workflow needs (`order_r`, `event_r`, `lead_r`).

Save. Copy **Client ID** and **Client Secret** before closing the dialog. The secret is not shown again.

### 2. Add the credential

In n8n, create a credential of type **OAuth2 API**.

| Field | Value |
| --- | --- |
| Grant Type | `Client Credentials` |
| Access Token URL | staging `https://staging.v3api.vilor.com/api/oauth/v1/token`; production `https://v3api.vilor.com/api/oauth/v1/token` |
| Client ID | client id from step 1 |
| Client Secret | client secret from step 1 |
| Scope | optional; `order_r` or a space-separated list; blank for every scope on the client |
| Authentication | `Header` |

`Header` sends the Basic header this token endpoint requires. Body authentication does not.

### 3. Fetch data

Add an **HTTP Request** node.

| Field | Value |
| --- | --- |
| Method | `GET` |
| URL | a URL from the list below |
| Authentication | `Generic Credential Type` |
| Generic Auth Type | `OAuth2 API`, then the credential from step 2 |

| Description | Staging URL |
| --- | --- |
| List events | `https://staging.v3api.vilor.com/api/ext/v1/events` |
| Show event | `https://staging.v3api.vilor.com/api/ext/v1/events/{id}` |
| List orders | `https://staging.v3api.vilor.com/api/ext/v1/orders` |
| Show order | `https://staging.v3api.vilor.com/api/ext/v1/orders/{id}` |
| List leads | `https://staging.v3api.vilor.com/api/ext/v1/leads` |
| Show lead | `https://staging.v3api.vilor.com/api/ext/v1/leads/{leadId}` |

Production uses the same paths on `https://v3api.vilor.com`.

There is no separate token node. The first run asks for a token with the credential and sends `Authorization: Bearer …`. A 401 makes n8n fetch a new token and retry.

To show one order, event, or lead, call the show URL with the UUID from `id`. Leave query and pagination off. The record is in `data`.

To read every list page, set the node **Options → Pagination**:

| Field | Value |
| --- | --- |
| Pagination Mode | `Update a Parameter in Each Request` |
| Parameters | Type `Query`, Name `page`, Value `{{ $pageCount + 1 }}` |
| Pagination Complete When | `Other` |
| Complete Expression | `{{ $response.body.next_page_url === null }}` |

Each page is one item. A **Split Out** node on `data` yields one item per order, event, or lead.

403 on a show means the creator no longer has the read privilege for that resource, or no longer belongs to the org. 404 means the id is missing, not a UUID, or not visible to that creator.

## Not supported

- authorization-code or refresh-token grants
- OIDC discovery, JWKS, or `id_token`
- PKCE (that belongs to SSO)
- writing orders, events, or leads through `/ext/v1` (`buyer_u` and `lead_u` have no external route)
- a consent screen
