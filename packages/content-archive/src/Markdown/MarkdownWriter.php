<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Markdown;

use Closure;
use Phil\ContentArchive\Internal\BlockWriter;
use Phil\Ujo\Document;
use Phil\Ujo\Text\PlainText;

/**
 * A UJO document written as the Markdown that `phil/markup` reads: every character of the text that Markdown would take
 * for syntax is escaped, a title of a link included, so that the text reads back as it was written.
 *
 * The document must be normalized, as `Ujo::decode()` and `Ujo::normalize()` give it. A block Markdown has no form for is
 * written as its text, and named in the result.
 */
final readonly class MarkdownWriter
{
    private PlainText $plain;

    public function __construct(?PlainText $plain = null)
    {
        $this->plain = $plain ?? new PlainText();
    }

    /**
     * @param (Closure(string): string)|null $address what replaces the address of each link, image and file
     */
    public function write(Document $document, ?Closure $address = null): MarkdownText
    {
        $writer = new BlockWriter($this->plain, $address ?? static fn (string $url): string => $url);
        $text = $writer->blocks($document->blocks);

        return new MarkdownText('' === $text ? '' : $text."\n", $writer->simplified());
    }
}
