<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Markdown;

/**
 * A UJO document written as Markdown, and the names of what Markdown says more simply than the document: a type of block,
 * `gallery`, a part of one, `image.stretched`, a tune, `tune.alignment`, or an inline element, `inline.u`.
 */
final readonly class MarkdownText
{
    /**
     * @param list<string> $simplified each once, sorted
     */
    public function __construct(
        public string $text,
        public array $simplified = [],
    ) {
    }
}
