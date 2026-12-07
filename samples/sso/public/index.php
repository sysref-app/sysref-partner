<?php

declare(strict_types=1);

/**
 * RP landing page: render samples/sso/README.md with this host as {RP_BASE}.
 *
 * DocumentRoot must be samples/sso/public/ (standalone RP).
 */

require_once dirname(__DIR__, 3) . '/src/Markdown.php';

$readmePath = dirname(__DIR__) . '/README.md';
$markdown = is_readable($readmePath) ? file_get_contents($readmePath) : false;
if (false === $markdown) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "README.md missing\n";
    exit;
}

$https = (! empty($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'])
    || (isset($_SERVER['SERVER_PORT']) && '443' === (string) $_SERVER['SERVER_PORT'])
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && 'https' === strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']));
$host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
if (! is_string($host) || '' === $host) {
    $host = '127.0.0.1';
}
$rpBase = ($https ? 'https' : 'http') . '://' . $host;

$markdown = str_replace(
    ['{RP_ORIGIN}', '{RP_BASE}'],
    [$rpBase, $rpBase],
    $markdown,
);

$body = \Markdown::toHtml($markdown);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>SSO sample RP</title>'
    . '<style>'
    . 'body{font:16px/1.5 system-ui,sans-serif;margin:0;padding:1.5rem;max-width:52rem}'
    . 'nav{margin:0 0 1.25rem;padding-bottom:.75rem;border-bottom:1px solid #ccc}'
    . 'nav a{margin-right:1rem}'
    . 'table{border-collapse:collapse;width:100%;margin:1rem 0}'
    . 'th,td{border:1px solid #ccc;padding:.4rem .55rem;text-align:left;vertical-align:top}'
    . 'code,pre{font-family:ui-monospace,monospace;font-size:.9em}'
    . 'pre{overflow:auto;padding:.75rem;background:#f6f6f6}'
    . '</style></head><body>'
    . '<nav>'
    . '<a href="/">README</a>'
    . '<a href="/start.php">start</a>'
    . '<a href="/admin.php">admin</a>'
    . '<a href="/callback.php">callback</a>'
    . '</nav>'
    . '<main>' . $body . '</main>'
    . '</body></html>';
