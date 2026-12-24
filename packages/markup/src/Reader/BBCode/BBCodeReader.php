<?php

declare(strict_types=1);

namespace Phil\Markup\Reader\BBCode;

use Override;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\Markdown\InlineParser;
use Phil\Markup\Reader\Markdown\Resolver;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\RawNormalizer;
use Phil\Markup\Reader\Reading;
use Phil\Ujo\Normalizer;

/**
 * BBCode read into a UJO document by this library's own analyser: the tags of forums — bold, italic, links, images,
 * quotes with their author, code with its language, lists, tables, headings, colors, alignment, spoilers — and the
 * extensions in the style of BBCode that give it every feature of the Markdown reader: footnotes, definition lists,
 * a table of contents, attributes, notes and boxes, columns, breaks, stat blocks and the other blocks of printed pages,
 * metadata and raw HTML, kept as `raw` blocks or escaped as text.
 *
 * Any text is a document, read in linear time: the reader never throws, except `InputTooLarge` for a source longer than
 * its `maxBytes`, refused before it is parsed, and `InputTooComplex` for one whose tables hold more than
 * `maxTableCells` cells, refused as they are read: rows `[tr]`, cells kept and cells folded into the last of their row
 * are each bounded by it as the tags are lexed, before the document is built; and for one whose variables, every use
 * counted, write more than its `maxBytes`, refused before the use one too many is copied; for one that holds more than
 * `maxNodes` other tags, refused as they are lexed; and for one whose document passes a limit of `phil/ujo`. The document is normalized by
 * `phil/ujo` before it is returned.
 */
final readonly class BBCodeReader implements MarkupReader
{
    /**
     * @param int<1, max> $maxBytes      the longest source read, in bytes; a longer one is refused
     * @param int<1, max> $maxTableCells the most cells its tables hold, together; one with more is refused
     * @param int<1, max> $maxNodes      the most tags it holds besides rows and cells; one with more is refused
     */
    public function __construct(
        private bool $rawHtml = false,
        private ?Normalizer $normalizer = null,
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxTableCells = self::DEFAULT_MAX_TABLE_CELLS,
        private int $maxNodes = self::DEFAULT_MAX_NODES,
    ) {
    }

    #[Override]
    public function read(string $source): Reading
    {
        InputTooLarge::check($source, $this->maxBytes);
        $parser = new Parser($this->maxTableCells, $this->maxNodes);
        $root = $parser->parse(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", "\u{FFFD}"], $source));
        $context = new Context($this->rawHtml, maxTableCells: $this->maxTableCells, maxExpandedBytes: $this->maxBytes);
        $inline = new InlineParser($context);
        $blocks = new Resolver($context, $inline)->document(new Builder($context, $inline, $parser->variables)->blocks($root, 0));

        return new Reading(RawNormalizer::document($this->normalizer, $blocks), $parser->metadata);
    }
}
