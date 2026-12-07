<?php

declare(strict_types=1);

require_once __DIR__ . '/AgentResponse.php';
require_once __DIR__ . '/Markdown.php';

/**
 * Serves sample README (rendered) and PHP source as HTML or agent JSON.
 *
 * Paths (via router.php, public/index.php, or samples/view.php):
 *   /samples/{id}/view              -> README.md (if present) + PHP file index
 *   /samples/{id}/view/README.md    -> README.md only
 *   /samples/{id}/view/{rel}.php    -> one file as escaped source
 *   /samples/view.php?sample={id}&file={rel}
 *
 * Formats: default HTML; ?format=json or Accept: application/json; ?format=md for README.
 *
 * Allows README.md at sample root and *.php under samples/{id}/; blocks path escape and .env*.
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
        $readme = $this->readReadme($sampleRoot);
        $format = $this->resolveFormat();

        if (null === $relFile || '' === $relFile) {
            $this->emitIndex(
                sampleId: $sampleId,
                sampleRel: $sampleRel,
                files: $files,
                readme: $readme,
                format: $format,
            );
        }

        $relFile = str_replace('\\', '/', $relFile);
        $relFile = ltrim($relFile, '/');

        if ('readme.md' === strtolower($relFile)) {
            if (null === $readme) {
                \AgentResponse::fail(
                    step: 'sample_source',
                    code: 'file_not_found',
                    message: 'No README.md in ' . $sampleRel,
                    httpStatus: 404,
                );
            }
            $this->emitReadme(
                sampleId: $sampleId,
                sampleRel: $sampleRel,
                files: $files,
                readme: $readme,
                format: $format,
            );
        }

        if (! preg_match('/^[a-z0-9][a-z0-9_\/.-]*\.php$/i', $relFile)
            || str_contains($relFile, '..')
            || preg_match('#(^|/)\.env#i', $relFile)
        ) {
            \AgentResponse::fail(
                step: 'sample_source',
                code: 'invalid_file',
                message: 'file must be README.md or a .php path under the sample',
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

    private function readReadme(string $sampleRoot): ?string
    {
        $abs = $sampleRoot . '/README.md';
        $realRoot = realpath($sampleRoot);
        $realFile = realpath($abs);
        if (false === $realRoot || false === $realFile
            || $realFile !== $realRoot . DIRECTORY_SEPARATOR . 'README.md'
            || ! is_file($realFile)
            || ! is_readable($realFile)
        ) {
            return null;
        }

        $markdown = file_get_contents($realFile);
        if (false === $markdown) {
            return null;
        }

        return $this->expandReadmePlaceholders(
            markdown: $markdown,
            sampleId: basename($sampleRoot),
        );
    }

    /**
     * Fill {RP_BASE} / {RP_ORIGIN} from the request host so register URLs are copy-paste ready.
     */
    private function expandReadmePlaceholders(string $markdown, string $sampleId): string
    {
        $origin = $this->requestOrigin();
        $sampleId = strtolower($sampleId);
        $rpBase = $origin . '/samples/' . $sampleId;

        return str_replace(
            ['{RP_ORIGIN}', '{RP_BASE}'],
            [$origin, $rpBase],
            $markdown,
        );
    }

    private function requestOrigin(): string
    {
        $https = (! empty($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'])
            || (isset($_SERVER['SERVER_PORT']) && '443' === (string) $_SERVER['SERVER_PORT'])
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
                && 'https' === strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']));
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
        if (! is_string($host) || '' === $host) {
            $host = '127.0.0.1';
        }

        return ($https ? 'https' : 'http') . '://' . $host;
    }

    /**
     * @param  list<string>  $files
     */
    private function emitIndex(
        string $sampleId,
        string $sampleRel,
        array $files,
        ?string $readme,
        string $format,
    ): never {
        if ('md' === $format) {
            if (null === $readme) {
                \AgentResponse::fail(
                    step: 'sample_source',
                    code: 'file_not_found',
                    message: 'No README.md in ' . $sampleRel,
                    httpStatus: 404,
                );
            }
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo $readme;
            exit;
        }

        if ('json' === $format) {
            \AgentResponse::ok(
                step: 'sample_source',
                data: [
                    'sample' => $sampleId,
                    'path' => $sampleRel,
                    'files' => $files,
                    'file' => null,
                    'source' => null,
                    'readme' => $readme,
                    'readme_html' => null === $readme ? null : \Markdown::toHtml($readme),
                ],
            );
        }

        $safeTitle = htmlspecialchars('Sample: ' . $sampleId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $links = [];
        foreach ($files as $file) {
            $href = '/samples/' . rawurlencode($sampleId) . '/view/' . $this->encodeRelPath($file);
            $links[] = '<li><a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
                . htmlspecialchars($file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</a></li>';
        }

        $readmeHtml = '';
        if (null !== $readme) {
            $readmeHtml = \Markdown::toHtml($readme);
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitle . '</title>'
            . '<link rel="stylesheet" href="/assets/style.css">'
            . '</head><body><main class="doc">'
            . $this->navHtml(sampleId: $sampleId, relFile: null, hasReadme: null !== $readme)
            . $readmeHtml
            . '<h2>PHP sources</h2>'
            . '<p>Read-only files under <code>'
            . htmlspecialchars($sampleRel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '/</code> (not executed).</p>'
            . '<ul>' . implode('', $links) . '</ul>'
            . '</main></body></html>';
        exit;
    }

    /**
     * @param  list<string>  $files
     */
    private function emitReadme(
        string $sampleId,
        string $sampleRel,
        array $files,
        string $readme,
        string $format,
    ): never {
        if ('md' === $format) {
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo $readme;
            exit;
        }

        if ('json' === $format) {
            \AgentResponse::ok(
                step: 'sample_source',
                data: [
                    'sample' => $sampleId,
                    'path' => $sampleRel,
                    'files' => $files,
                    'file' => 'README.md',
                    'source' => null,
                    'readme' => $readme,
                    'readme_html' => \Markdown::toHtml($readme),
                ],
            );
        }

        $title = $sampleRel . '/README.md';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitle . '</title>'
            . '<link rel="stylesheet" href="/assets/style.css">'
            . '</head><body><main class="doc">'
            . $this->navHtml(sampleId: $sampleId, relFile: 'README.md', hasReadme: true)
            . \Markdown::toHtml($readme)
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
                    'readme' => null,
                    'readme_html' => null,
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
            . '<link rel="stylesheet" href="/assets/style.css">'
            . '</head><body><main class="doc">'
            . $this->navHtml(sampleId: $sampleId, relFile: $relFile, hasReadme: true)
            . '<h1><code>' . $safeTitle . '</code></h1>'
            . '<pre><code class="language-php">' . $safeSource . '</code></pre>'
            . '</main></body></html>';
        exit;
    }

    private function navHtml(string $sampleId, ?string $relFile, bool $hasReadme): string
    {
        $indexHref = '/samples/' . rawurlencode($sampleId) . '/view';
        $jsonHref = $indexHref
            . (null !== $relFile ? '/' . $this->encodeRelPath($relFile) : '')
            . '?format=json';

        $docHref = '/docs/' . rawurlencode($sampleId);
        $html = '<nav class="doc-nav"><a href="/docs/">Partner docs</a>'
            . ' · <a href="' . htmlspecialchars($docHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . htmlspecialchars($sampleId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>'
            . ' · <a href="' . htmlspecialchars($indexHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">sample</a>';

        if ($hasReadme) {
            $readmeHref = $indexHref . '/README.md';
            $html .= ' · <a href="' . htmlspecialchars($readmeHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '">README</a>';
        }

        $html .= ' · <a href="' . htmlspecialchars($jsonHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">json</a>';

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
            if (in_array($format, ['json', 'md', 'html'], true)) {
                return $format;
            }
        }

        if (\AgentResponse::wantsJson()) {
            return 'json';
        }

        return 'html';
    }
}
