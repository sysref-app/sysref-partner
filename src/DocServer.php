<?php

declare(strict_types=1);

require_once __DIR__ . '/AgentResponse.php';
require_once __DIR__ . '/Markdown.php';

/**
 * Serves partner Markdown docs for browsers and agents.
 *
 * Paths:
 *   /           -> redirect /docs/
 *   /docs/      -> docs/index.md
 *   /docs/{id}  -> docs/{id}.md
 *
 * Formats:
 *   default HTML
 *   ?format=json or Accept: application/json
 *   ?format=md   raw Markdown text/markdown
 */
final class DocServer
{
    public function __construct(
        private readonly string $repoRoot,
    ) {}

    public function handle(string $requestPath): never
    {
        $path = '/' . trim($requestPath, '/');
        if ('/' === $path || '' === $path) {
            header('Location: /docs/', true, 302);
            exit;
        }

        if (! str_starts_with($path, '/docs')) {
            \AgentResponse::fail(
                step: 'doc',
                code: 'not_found',
                message: 'Unknown path: ' . $path,
                httpStatus: 404,
            );
        }

        $rest = trim(substr($path, strlen('/docs')), '/');
        if ('' === $rest || 'index' === $rest || 'index.md' === $rest) {
            $docId = 'index';
            $rel = 'docs/index.md';
        } else {
            $rest = preg_replace('/\.md$/i', '', $rest) ?? $rest;
            if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $rest)) {
                \AgentResponse::fail(
                    step: 'doc',
                    code: 'invalid_doc_id',
                    message: 'Doc id must be alphanumeric, underscore, or hyphen',
                    httpStatus: 400,
                );
            }
            $docId = strtolower($rest);
            $rel = 'docs/' . $docId . '.md';
        }

        $abs = $this->repoRoot . '/' . $rel;
        if (! is_file($abs) || ! is_readable($abs)) {
            \AgentResponse::fail(
                step: 'doc',
                code: 'doc_not_found',
                message: 'No doc at ' . $rel,
                httpStatus: 404,
            );
        }

        $markdown = file_get_contents($abs);
        if (false === $markdown) {
            \AgentResponse::fail(
                step: 'doc',
                code: 'doc_read_failed',
                message: 'Failed to read ' . $rel,
                httpStatus: 500,
            );
        }

        $title = \Markdown::title($markdown);
        $format = $this->resolveFormat();

        if ('json' === $format) {
            \AgentResponse::ok(
                step: 'doc',
                data: [
                    'id' => $docId,
                    'path' => $rel,
                    'title' => $title,
                    'markdown' => $markdown,
                    'html' => \Markdown::toHtml($markdown),
                ],
            );
        }

        if ('md' === $format) {
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo $markdown;
            exit;
        }

        $body = \Markdown::toHtml($markdown);
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $safeTitle . '</title>'
            . '<link rel="stylesheet" href="/public/assets/style.css">'
            . '</head><body><main class="doc">'
            . '<nav class="doc-nav"><a href="/docs/">Partner docs</a>'
            . ' · <a href="/docs/?format=json">json</a>'
            . ' · <a href="/docs/?format=md">md</a></nav>'
            . $body
            . '</main>'
            . '<script src="https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.min.js"></script>'
            . '<script>mermaid.initialize({ startOnLoad: true, securityLevel: "loose" });</script>'
            . '</body></html>';
        exit;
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
