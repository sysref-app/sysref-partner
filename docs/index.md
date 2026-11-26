# Partner docs index

Agent-oriented index. Prefer this file for discovery; each topic doc uses stable section ids and fixed field names.

## Topics

| id | path | summary |
| --- | --- | --- |
| `customer-sso` | [customer-sso.md](./customer-sso.md) | Customer SSO relying-party login (PKCE S256 + client secret); sample under `samples/customer-sso/` ([view](/samples/customer-sso/view)) |

## Conventions

- Docs in this repo describe the partner integration surface only.
- Doc server: `?format=json` (envelope `step: doc`, keys `id` `path` `title` `markdown` `html`), `?format=md` (raw), default HTML.
- HTTP samples return JSON envelopes with keys: `ok`, `step`, `data`, `error` (see sample README).
- Customer SSO does not use OIDC discovery, JWKS, `id_token`, or refresh tokens.
