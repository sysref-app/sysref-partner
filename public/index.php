<?php

declare(strict_types=1);

/**
 * Front controller for partner docs and sample source browser.
 *
 * Production DocumentRoot is partner/public/. Sample RP scripts
 * (start/callback/admin) need their own docroot at samples/sso/public/.
 */
$repoRoot = dirname(__DIR__);

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (! is_string($requestPath) || '' === $requestPath) {
    $requestPath = '/';
}
$requestPath = rawurldecode($requestPath);

if (preg_match('#^/samples/([a-z0-9][a-z0-9_-]*)/view(?:/(.*))?$#i', $requestPath, $viewMatch)) {
    require_once $repoRoot . '/src/SampleSourceServer.php';
    $relFile = $viewMatch[2] ?? null;
    if (is_string($relFile) && '' === $relFile) {
        $relFile = null;
    }
    (new \SampleSourceServer($repoRoot))->handle(
        sampleId: $viewMatch[1],
        relFile: is_string($relFile) ? $relFile : null,
    );
}

// Same-host RP entry scripts (partner docs host as the sample RP).
if (preg_match(
    '#^/samples/([a-z0-9][a-z0-9_-]*)/(start|callback|admin)\.php$#i',
    $requestPath,
    $entryMatch,
)) {
    $entryFile = $repoRoot . '/samples/' . strtolower($entryMatch[1])
        . '/public/' . strtolower($entryMatch[2]) . '.php';
    if (is_file($entryFile)) {
        require $entryFile;
        exit;
    }
}

require_once $repoRoot . '/src/DocServer.php';

(new \DocServer($repoRoot))->handle($requestPath);
