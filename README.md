# Sysref partner

Partner docs and sample apps for Sysref integrations.

## Production

- Set the web server DocumentRoot to `partner/public/`. Only that folder is web-reachable.
- Apache: enable `mod_rewrite` and `mod_headers`; `AllowOverride` must allow `FileInfo` and `Options` for `public/.htaccess`.
- Do not expose `router.php` or `php -S`.
- Samples (`/samples/*`) are not served by the production docroot. To host the SSO sample as a test RP, use its own docroot `samples/sso/public/` (see `samples/sso/README.md`).
- PHP: `display_errors = Off`. Serve over HTTPS only.

## Run (PHP built-in dev server)

```sh
cd partner
php -S 127.0.0.1:8090 -t public router.php
```

| URL | Purpose |
| --- | --- |
| `http://127.0.0.1:8090/docs/` | Partner docs hub (HTML) |
| `http://127.0.0.1:8090/docs/?format=json` | Same doc as agent JSON envelope |
| `http://127.0.0.1:8090/docs/?format=md` | Raw Markdown |
| `http://127.0.0.1:8090/docs/sso` | SSO guide |
| `http://127.0.0.1:8090/samples/sso/view` | SSO sample README (rendered) + PHP source browser |
| `http://127.0.0.1:8090/samples/sso/view/README.md` | SSO sample README only |
| `http://127.0.0.1:8090/samples/sso/start.php` | SSO sample `start_url` |

## Layout

| Path | Purpose |
| --- | --- |
| `docs/` | Partner guides (Markdown; agent-friendly headings and fixed key names) |
| `samples/` | Runnable third-party samples; `/samples/{id}/view` reads PHP as source |
| `public/` | Production docroot: front controller (`index.php`) + `assets/` |
| `router.php` | Dev-only `php -S` router (denies private trees; runs samples; docs via `public/`) |
| `src/` | Shared PHP helpers (not web-reachable) |
| `storage/` | Runtime only (not web-reachable; gitignored contents) |

## First sample

See `samples/sso/` and `docs/sso.md`.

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
