<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * The language of a template's body, which says how the values are written into it. The body itself is never escaped:
 * it is the text of the people who manage the templates. Every value — a field, a variable — is.
 */
enum Format: string
{
    /** Plain text: values are written as they are. */
    case Text = 'text';

    /**
     * Markdown: the punctuation of values is escaped, so a value never becomes a link — bare addresses included —, an
     * image, a heading or a list.
     */
    case Markdown = 'markdown';

    /** HTML: values are written as text, `<`, `>`, `&` and quotes escaped. */
    case Html = 'html';

    /**
     * A UJO document, the JSON of a block editor: each value is written as text into the inline HTML of the blocks, as
     * in HTML, and a block may be repeated for each row or kept on a condition.
     */
    case Ujo = 'ujo';

    public function escape(string $value): string
    {
        return match ($this) {
            self::Text => $value,
            self::Markdown => self::escapeMarkdown($value),
            self::Html, self::Ujo => htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
        };
    }

    private static function escapeMarkdown(string $value): string
    {
        // Inline: what opens a link, an image, an emphasis, code, raw HTML, an entity, a table cell or, with `@`, the bare
        // email address GFM links.
        $escaped = addcslashes($value, '\\`*_[]<>!|~&{}@');

        // The bare web addresses GFM links: an escape inside `www.` and after the scheme breaks the match of cmark-gfm and
        // league/commonmark alike, and is not written.
        $escaped = (string) preg_replace(['/(www)\./i', '/(https?|ftp):(?=\/\/)/i'], ['$1\\\\.', '$1\\\\:'], $escaped);

        $lines = explode("\n", $escaped);

        foreach ($lines as $index => $line) {
            $rest = ltrim($line, " \t");
            $indent = str_repeat("\u{00A0}", \strlen($line) - \strlen($rest));

            // Each line: what starts a heading, a list, a quote or a setext underline, after the indentation, which is
            // kept as non-breaking spaces so the line never becomes a code block.
            if (1 === preg_match('/^(?:[#\-+=]|\d{1,9}[.)])/', $rest, $match)) {
                $rest = substr($match[0], 0, -1).'\\'.substr($rest, \strlen($match[0]) - 1);
            }

            $lines[$index] = $indent.$rest;
        }

        return implode("\n", $lines);
    }
}
