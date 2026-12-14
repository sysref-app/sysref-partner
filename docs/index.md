# Partner docs

| topic id | doc | notes |
| --- | --- | --- |
| `sso` | [sso.md](./sso.md) | SSO relying-party login (PKCE S256 + client secret); phase 1 Customer subject; sample under `samples/sso/` ([view](/samples/sso/view)) |
| `oauth` | [oauth.md](./oauth.md) | Machine client-credentials token and `/ext/v1` reads (events, orders, leads); n8n setup in that doc |

## Notes

- SSO does not use OIDC discovery, JWKS, `id_token`, or refresh tokens.
- OAuth does not log a person in. It is client credentials only: Basic auth, opaque bearer token, no refresh token.
