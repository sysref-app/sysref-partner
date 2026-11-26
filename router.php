<?php

declare(strict_types=1);

/**
 * Router for `php -S 127.0.0.1:8090 router.php`.
 *
 * - Denies src/, storage/, .git, .env
 * - Runs /samples/.../*.php entry scripts in place
 * - Serves /public/assets/* as static files
 * - Everything else -> public/index.php (docs)
 */

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (! is_string($uri) || '' === $uri) {
    $uri = '/';
}
$uri = rawurldecode($uri);

if (preg_match('#^/(src|storage|\.git)(/|$)#i', $uri)
    || preg_match('#(^|/)\.env#i', $uri)
    || preg_match('#/lib(/|$)#i', $uri)
    || preg_match('#(^|/)config\.php$#i', $uri)
) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'step' => 'router',
        'data' => null,
        'error' => [
            'code' => 'forbidden',
            'message' => 'Path is not web-reachable',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return true;
}

$root = __DIR__;
$file = $root . $uri;

if (preg_match('#^/samples/.+\.php$#', $uri) && is_file($file)) {
    require $file;
    return true;
}

if (preg_match('#^/public/assets/.+#', $uri) && is_file($file) && ! is_dir($file)) {
    return false;
}

require $root . '/public/index.php';
return true;
