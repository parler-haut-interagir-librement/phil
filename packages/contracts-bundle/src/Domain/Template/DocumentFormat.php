<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Template;

/**
 * The language of a template's body, which says how a field's value is escaped into it: a value fills a field, it
 * never adds markup.
 */
enum DocumentFormat: string
{
    case Text = 'text';
    case Markdown = 'markdown';
    case Html = 'html';

    public function escape(string $value): string
    {
        return match ($this) {
            self::Text => $value,
            // Every ASCII punctuation character may be backslash-escaped in CommonMark, which then reads it as text.
            self::Markdown => addcslashes($value, '\\`*_{}[]()#+-.!|<>~&'),
            self::Html => htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
        };
    }
}
