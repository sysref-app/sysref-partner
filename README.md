# Sysref partner

Partner docs and sample apps for Sysref integrations.

## Production

- Set the web server DocumentRoot to `partner/public/`. Only that folder is web-reachable.
- Apache: enable `mod_rewrite` and `mod_headers`; `AllowOverride` must allow `FileInfo` and `Options` for `public/.htaccess`.
- Do not expose `router.php` or `php -S`.
- Samples (`/samples/*`) are not served by the production docroot. To host the SSO sample as a test RP, use its own docroot `samples/sso/public/` (see `samples/sso/README.md`).
- PHP: `display_errors = Off`. Serve over HTTPS only.

## Run (PHP built-in dev server)

From `partner/`, start the built-in server with document root `public` and router `router.php`. Open the paths below on the host that process is serving. Do not use `php -S` in production.

```sh
cd partner
php -S localhost:8090 -t public router.php
```

| Path | Purpose |
| --- | --- |
| `/docs/` | Partner docs hub (HTML) |
| `/docs/?format=json` | Same doc as agent JSON envelope |
| `/docs/?format=md` | Raw Markdown |
| `/docs/sso` | SSO guide |
| `/docs/oauth` | OAuth machine-client guide |
| `/samples/sso/view` | SSO sample README (rendered) + PHP source browser |
| `/samples/sso/view/README.md` | SSO sample README only |
| `/samples/sso/start.php?env=staging` | SSO sample start for the staging row |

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
