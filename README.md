# Sysref partner

Partner docs and sample apps for Sysref integrations.

Apache: root and private-tree `.htaccess` deny direct access to secrets and non-web trees. Serve `samples/` from a vhost that aliases this tree, or run the built-in PHP doc server below.

## Run (PHP built-in doc server)

```sh
php -S 127.0.0.1:8090 router.php
```

| URL | Purpose |
| --- | --- |
| `http://127.0.0.1:8090/docs/` | Partner docs hub (HTML) |
| `http://127.0.0.1:8090/docs/?format=json` | Same doc as agent JSON envelope |
| `http://127.0.0.1:8090/docs/?format=md` | Raw Markdown |
| `http://127.0.0.1:8090/docs/customer-sso` | Customer SSO guide |
| `http://127.0.0.1:8090/samples/customer-sso/view` | SSO sample PHP source browser |
| `http://127.0.0.1:8090/samples/customer-sso/start.php` | SSO sample `start_url` |

## Layout

| Path | Purpose |
| --- | --- |
| `docs/` | Partner guides (Markdown; agent-friendly headings and fixed key names) |
| `samples/` | Runnable third-party samples; `/samples/{id}/view` reads PHP as source |
| `public/` | Front controller + static assets for the doc server |
| `router.php` | `php -S` router (denies private trees; runs samples; docs via `public/`) |
| `src/` | Shared PHP helpers (not web-reachable) |
| `storage/` | Runtime only (not web-reachable; gitignored contents) |

## First sample

See `samples/customer-sso/` and `docs/customer-sso.md`.

## Agent response envelope

Docs (`step: doc`) and samples share:

```json
{
  "ok": true,
  "step": "start",
  "data": {},
  "error": null
}
```

Doc JSON `data` keys: `id`, `path`, `title`, `markdown`, `html`.

Use `?format=json` or `Accept: application/json` on `start.php` to skip the browser redirect.
