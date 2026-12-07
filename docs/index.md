# Partner docs index

Agent-oriented index. Prefer this file for discovery; each topic doc uses stable section ids and fixed field names.

## Topics

| id | path | summary |
| --- | --- | --- |
| `customer-sso` | [customer-sso.md](./customer-sso.md) | Customer SSO relying-party login (PKCE S256 + client secret); multi-target sample (`local` / `staging` / `production`) under `samples/customer-sso/` |

## Conventions

- Behaviour truth for the platform lives in host `docs/shared` contracts. This repo describes the partner integration surface only.
- HTTP samples return JSON envelopes with keys: `ok`, `step`, `data`, `error` (see sample README).
- Do not invent OIDC discovery, JWKS, `id_token`, or refresh tokens for Customer SSO phase 1.
