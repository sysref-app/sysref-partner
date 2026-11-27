<?php

declare(strict_types=1);

require_once __DIR__ . '/AgentResponse.php';

/**
 * Serves sample PHP source as HTML or agent JSON (does not execute the files).
 *
 * Paths (via router.php or samples/view.php):
 *   /samples/{id}/view              -> file index
 *   /samples/{id}/view/{rel}.php    -> one file as escaped source
 *   /samples/view.php?sample={id}&file={rel}
 *
 * Formats: default HTML; ?format=json or Accept: application/json.
 *
 * Only *.php under samples/{id}/; blocks path escape and .env*.
 */
final class SampleSourceServer
{
    public function __construct(
        private readonly string $repoRoot,
    ) {}

    public function handle(?string $sampleId, ?string $relFile): never
    {
        if (null === $sampleId || '' === $sampleId) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'missing_sample',
                message: 'sample id is required',
                httpStatus: 400,
            );
        }

        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $sampleId)) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'invalid_sample_id',
                message: 'Sample id must be alphanumeric, underscore, or hyphen',
                httpStatus: 400,
            );
        }

        $sampleId = strtolower($sampleId);
        $sampleRel = 'samples/' . $sampleId;
        $sampleRoot = $this->repoRoot . '/' . $sampleRel;
        if (! is_dir($sampleRoot)) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'sample_not_found',
                message: 'No sample at ' . $sampleRel,
                httpStatus: 404,
            );
        }

        $files = $this->listPhpFiles($sampleRoot);
        $format = $this->resolveFormat();

        if (null === $relFile || '' === $relFile) {
            $this->emitIndex(
                sampleId: $sampleId,
                sampleRel: $sampleRel,
                files: $files,
                format: $format,
            );
        }

        $relFile = str_replace('\\', '/', $relFile);
        $relFile = ltrim($relFile, '/');
        if (! preg_match('/^[a-z0-9][a-z0-9_\/.-]*\.php$/i', $relFile)
            || str_contains($relFile, '..')
            || preg_match('#(^|/)\.env#i', $relFile)
        ) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'invalid_file',
                message: 'file must be a .php path under the sample',
                httpStatus: 400,
            );
        }

        if (! in_array($relFile, $files, true)) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'file_not_found',
                message: 'No PHP file ' . $relFile . ' in ' . $sampleRel,
                httpStatus: 404,
            );
        }

        $abs = $sampleRoot . '/' . $relFile;
        $realRoot = realpath($sampleRoot);
        $realFile = realpath($abs);
        if (false === $realRoot || false === $realFile
            || ! str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR)
            || ! is_file($realFile)
            || ! is_readable($realFile)
        ) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'file_not_found',
                message: 'No readable PHP file at ' . $sampleRel . '/' . $relFile,
                httpStatus: 404,
            );
        }

        $source = file_get_contents($realFile);
        if (false === $source) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'file_read_failed',
                message: 'Failed to read ' . $sampleRel . '/' . $relFile,
                httpStatus: 500,
            );
        }

        $this->emitFile(
            sampleId: $sampleId,
            sampleRel: $sampleRel,
            files: $files,
            relFile: $relFile,
            source: $source,
            format: $format,
        );
    }

    /**
     * @return list<string>
     */
    private function listPhpFiles(string $sampleRoot): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $sampleRoot,
                \FilesystemIterator::SKIP_DOTS,
            ),
        );

        foreach ($iterator as $item) {
            if (! $item instanceof \SplFileInfo || ! $item->isFile()) {
                continue;
            }
            $name = $item->getFilename();
            if (! str_ends_with(strtolower($name), '.php')) {
                continue;
            }
            if (preg_match('/^\.env/i', $name)) {
                continue;
            }
            $full = $item->getPathname();
            $rel = substr($full, strlen($sampleRoot) + 1);
            $rel = str_replace('\\', '/', $rel);
            if (str_contains($rel, '..')) {
                continue;
            }
            $files[] = $rel;
        }

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param  list<string>  $files
     */
    private function emitIndex(
        string $sampleId,
        string $sampleRel,
        array $files,
        string $format,
    ): never {
        if ('json' === $format) {
            \AgentResponse::ok(
                step: 'sample_source',
                data: [
                    'sample' => $sampleId,
                    'path' => $sampleRel,
                    'files' => $files,
                    'file' => null,
                    'source' => null,
                ],
            );
        }

        $safeTitle = htmlspecialchars('Sample source: ' . $sampleId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $links = [];
        foreach ($files as $file) {
            $href = '/samples/' . rawurlencode($sampleId) . '/view/' . $this->encodeRelPath($file);
            $links[] = '<li><a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
                . htmlspecialchars($file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</a></li>';
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitle . '</title>'
            . '<link rel="stylesheet" href="/public/assets/style.css">'
            . '</head><body><main class="doc">'
            . $this->navHtml(sampleId: $sampleId, relFile: null)
            . '<h1>' . $safeTitle . '</h1>'
            . '<p>PHP sources under <code>'
            . htmlspecialchars($sampleRel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '/</code> (read-only; not executed).</p>'
            . '<ul>' . implode('', $links) . '</ul>'
            . '</main></body></html>';
        exit;
    }

    /**
     * @param  list<string>  $files
     */
    private function emitFile(
        string $sampleId,
        string $sampleRel,
        array $files,
        string $relFile,
        string $source,
        string $format,
    ): never {
        if ('json' === $format) {
            \AgentResponse::ok(
                step: 'sample_source',
                data: [
                    'sample' => $sampleId,
                    'path' => $sampleRel,
                    'files' => $files,
                    'file' => $relFile,
                    'source' => $source,
                ],
            );
        }

        $title = $sampleRel . '/' . $relFile;
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeSource = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitle . '</title>'
            . '<link rel="stylesheet" href="/public/assets/style.css">'
            . '</head><body><main class="doc">'
            . $this->navHtml(sampleId: $sampleId, relFile: $relFile)
            . '<h1><code>' . $safeTitle . '</code></h1>'
            . '<pre><code class="language-php">' . $safeSource . '</code></pre>'
            . '</main></body></html>';
        exit;
    }

    private function navHtml(string $sampleId, ?string $relFile): string
    {
        $indexHref = '/samples/' . rawurlencode($sampleId) . '/view';
        $jsonHref = $indexHref
            . (null !== $relFile ? '/' . $this->encodeRelPath($relFile) : '')
            . '?format=json';

        $docHref = '/docs/' . rawurlencode($sampleId);
        $html = '<nav class="doc-nav"><a href="/docs/">Partner docs</a>'
            . ' · <a href="' . htmlspecialchars($docHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . htmlspecialchars($sampleId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>'
            . ' · <a href="' . htmlspecialchars($indexHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">sample files</a>'
            . ' · <a href="' . htmlspecialchars($jsonHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">json</a>';

        if (null !== $relFile) {
            $html .= ' · <code>'
                . htmlspecialchars($relFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</code>';
        }

        return $html . '</nav>';
    }

    private function encodeRelPath(string $relFile): string
    {
        $parts = explode('/', $relFile);
        $encoded = [];
        foreach ($parts as $part) {
            $encoded[] = rawurlencode($part);
        }

        return implode('/', $encoded);
    }

    private function resolveFormat(): string
    {
        $format = $_GET['format'] ?? null;
        if (is_string($format)) {
            $format = strtolower($format);
            if (in_array($format, ['json', 'html'], true)) {
                return $format;
            }
        }

        if (\AgentResponse::wantsJson()) {
            return 'json';
        }

        return 'html';
    }
}
