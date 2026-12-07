<?php

declare(strict_types=1);

/**
 * Dev-only router for `php -S` with document root `public` and this file as the router (run from partner/).
 *
 * - Denies src/, storage/, .git, dotfiles, lib/, config.php, and any ".." segment
 * - Sample source browser: /samples/{id}/view[/{rel}.php] (read-only; before lib deny)
 * - Runs /samples/{id}/{name}.php from samples/{id}/public/{name}.php (not config.php / lib/)
 * - Serves /assets/* from public/ as static files
 * - Everything else -> public/index.php (docs)
 *
 * Production: do not use this file. Point the web server docroot at public/ (see README.md).
 */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (! is_string($uri) || '' === $uri) {
    $uri = '/';
}
$uri = rawurldecode($uri);

$root = __DIR__;

if (preg_match('#^/samples/([a-z0-9][a-z0-9_-]*)/view(?:/(.*))?$#i', $uri, $viewMatch)) {
    require_once $root . '/src/SampleSourceServer.php';
    $relFile = $viewMatch[2] ?? null;
    if (is_string($relFile) && '' === $relFile) {
        $relFile = null;
    }
    (new \SampleSourceServer($root))->handle(
        sampleId: $viewMatch[1],
        relFile: is_string($relFile) ? $relFile : null,
    );
}

$isForbidden = str_contains($uri, '..')
    || str_contains($uri, "\0")
    || preg_match('#^/(src|storage|\.git)(/|$)#i', $uri)
    || preg_match('#(^|/)\.#', $uri)
    || preg_match('#/lib(/|$)#i', $uri)
    || preg_match('#(^|/)config\.php$#i', $uri);

if ($isForbidden) {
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

// Entry scripts live in samples/{id}/public/; keep the short /samples/{id}/{name}.php URL.
if (preg_match('#^/samples/([a-z0-9][a-z0-9_-]*)/([a-z0-9][a-z0-9_-]*)\.php$#i', $uri, $entryMatch)) {
    $entryFile = $root . '/samples/' . $entryMatch[1] . '/public/' . $entryMatch[2] . '.php';
    if (is_file($entryFile)) {
        require $entryFile;

        return true;
    }
}

if (preg_match('#^/assets/.+#', $uri) && is_file($root . '/public' . $uri)) {
    return false;
}

require $root . '/public/index.php';

return true;
