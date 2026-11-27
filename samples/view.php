<?php

declare(strict_types=1);

/**
 * Apache / direct entry for the shared sample source browser.
 *
 * Prefer pretty URLs via router.php:
 *   /samples/{id}/view
 *   /samples/{id}/view/{rel}.php
 *
 * Query fallback:
 *   /samples/view.php?sample={id}
 *   /samples/view.php?sample={id}&file={rel}.php
 */
$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/src/SampleSourceServer.php';

$sampleId = $_GET['sample'] ?? null;
$relFile = $_GET['file'] ?? null;
if (! is_string($sampleId)) {
    $sampleId = null;
}
if (! is_string($relFile)) {
    $relFile = null;
}

(new \SampleSourceServer($repoRoot))->handle(
    sampleId: $sampleId,
    relFile: $relFile,
);
