<?php

declare(strict_types=1);

/**
 * Minimal Markdown -> HTML for partner docs (no Composer).
 * Covers headings, fenced code, tables, lists, paragraphs, inline code/links/bold.
 */
final class Markdown
{
    public static function toHtml(string $markdown): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $markdown) ?: [];
        $html = [];
        $inCode = false;
        $codeLang = '';
        $codeBuf = [];
        $inUl = false;
        $inTable = false;

        $closeLists = static function () use (&$html, &$inUl): void {
            if ($inUl) {
                $html[] = '</ul>';
                $inUl = false;
            }
        };
        $closeTable = static function () use (&$html, &$inTable): void {
            if ($inTable) {
                $html[] = '</tbody></table>';
                $inTable = false;
            }
        };

        foreach ($lines as $line) {
            if ($inCode) {
                if (str_starts_with($line, '```')) {
                    $html[] = self::fencedHtml(
                        lang: $codeLang,
                        body: implode("\n", $codeBuf),
                    );
                    $inCode = false;
                    $codeLang = '';
                    $codeBuf = [];
                } else {
                    $codeBuf[] = $line;
                }
                continue;
            }

            if (preg_match('/^```(\w*)\s*$/', $line, $m)) {
                $closeLists();
                $closeTable();
                $inCode = true;
                $codeLang = $m[1];
                $codeBuf = [];
                continue;
            }

            if (preg_match('/^\|(.+)\|\s*$/', $line, $m)) {
                $closeLists();
                $cells = array_map('trim', explode('|', trim($m[1], '|')));
                $isSep = true;
                foreach ($cells as $cell) {
                    if (! preg_match('/^:?-+:?$/', $cell)) {
                        $isSep = false;
                        break;
                    }
                }
                if ($isSep) {
                    continue;
                }
                if (! $inTable) {
                    $html[] = '<table><thead><tr>';
                    foreach ($cells as $cell) {
                        $html[] = '<th>' . self::inline($cell) . '</th>';
                    }
                    $html[] = '</tr></thead><tbody>';
                    $inTable = true;
                } else {
                    $html[] = '<tr>';
                    foreach ($cells as $cell) {
                        $html[] = '<td>' . self::inline($cell) . '</td>';
                    }
                    $html[] = '</tr>';
                }
                continue;
            }
            $closeTable();

            if (preg_match('/^(#{1,6})\s+(.+)$/', $line, $m)) {
                $closeLists();
                $level = strlen($m[1]);
                $html[] = '<h' . $level . '>' . self::inline($m[2]) . '</h' . $level . '>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/', $line, $m)) {
                if (! $inUl) {
                    $html[] = '<ul>';
                    $inUl = true;
                }
                $html[] = '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }
            $closeLists();

            if ('' === trim($line)) {
                continue;
            }

            $html[] = '<p>' . self::inline($line) . '</p>';
        }

        $closeLists();
        $closeTable();
        if ($inCode) {
            $html[] = self::fencedHtml(lang: $codeLang, body: implode("\n", $codeBuf));
        }

        return implode("\n", $html);
    }

    public static function title(string $markdown): string
    {
        if (preg_match('/^#\s+(.+)$/m', $markdown, $m)) {
            return trim($m[1]);
        }

        return 'Doc';
    }

    /**
     * Mermaid needs raw diagram text (quoted labels); other fences stay escaped.
     */
    private static function fencedHtml(string $lang, string $body): string
    {
        if ('mermaid' === strtolower($lang)) {
            return '<pre class="mermaid">' . self::escMermaid($body) . '</pre>';
        }

        return '<pre><code'
            . ('' !== $lang ? ' class="language-' . self::esc($lang) . '"' : '')
            . '>' . self::esc($body) . '</code></pre>';
    }

    private static function inline(string $text): string
    {
        $text = self::esc($text);
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text) ?? $text;
        $text = preg_replace(
            '/\[([^\]]+)\]\(([^)]+)\)/',
            '<a href="$2">$1</a>',
            $text,
        ) ?? $text;
        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;

        return $text;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Keep Mermaid syntax intact; only block HTML tag breakout. */
    private static function escMermaid(string $text): string
    {
        return str_replace(['</', '<!--'], ['&lt;/', '&lt;!--'], $text);
    }
}
