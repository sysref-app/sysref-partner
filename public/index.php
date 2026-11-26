<?php

declare(strict_types=1);

/**
 * Front controller for partner docs (and unknown routes).
 * Sample RP scripts under /samples/*.php are handled by router.php directly.
 */

$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/src/DocServer.php';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (! is_string($requestPath) || '' === $requestPath) {
    $requestPath = '/';
}

(new DocServer($repoRoot))->handle($requestPath);
