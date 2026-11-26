# Sysref partner

Partner docs and sample apps for Sysref integrations.

Apache: root and private-tree `.htaccess` deny direct access to secrets and non-web trees. Serve `samples/` (and optional static docs) from a vhost docroot or alias into this tree.

## Layout

| Path | Purpose |
| --- | --- |
| `docs/` | Partner guides (Markdown; agent-friendly headings and fixed key names) |
| `samples/` | Runnable third-party samples |
| `src/` | Shared PHP helpers (not web-reachable) |
| `storage/` | Runtime only (not web-reachable; gitignored contents) |

## First sample

See `samples/customer-sso/` and `docs/customer-sso.md`.

## Agent response envelope (samples)

```json
{
  "ok": true,
  "step": "start",
  "data": {},
  "error": null
}
```

Use `?format=json` or `Accept: application/json` on `start.php` to skip the browser redirect.
