<?php

declare(strict_types=1);

namespace Phil\Markup\Reader\Creole;

use Override;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\Reading;
use Phil\Markup\Reader\Wiki\Pipeline;
use Phil\Markup\Reader\Wiki\WikiLinks;
use Phil\Ujo\Normalizer;

/**
 * Creole 1.0, with its additions, read into a UJO document by this library's own analyser: headings, bold, italic,
 * links, images, lists, tables, `{{{nowiki}}}` and preformatted text, line breaks, the escape `~` and rules;
 * monospace, superscript, subscript, underline, terms, definitions, indents and quotes; and the extensions in its own
 * style, placeholders `<<footnote>>…<</footnote>>`, `<<toc>>`, `<<note title="…">>…<</note>>`, that give it every
 * feature of the Markdown reader. Raw HTML, `<<html>>`, is kept as a `raw` block or escaped as text.
 *
 * Any text is a document, read in linear time: the reader never throws, except `InputTooLarge` for a source longer than
 * its `maxBytes`, refused before it is parsed, and `InputTooComplex` for one whose tables hold more than
 * `maxTableCells` cells, refused as they are read, or whose variables, every use counted, write more than its
 * `maxBytes`, refused before the use one too many is copied. The document is normalized by `phil/ujo` before it is
 * returned.
 */
final readonly class CreoleReader implements MarkupReader
{
    /**
     * @param int<1, max> $maxBytes      the longest source read, in bytes; a longer one is refused
     * @param int<1, max> $maxTableCells the most cells its tables hold, together; one with more is refused
     */
    public function __construct(
        private bool $rawHtml = false,
        private ?Normalizer $normalizer = null,
        private WikiLinks $links = new WikiLinks(),
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxTableCells = self::DEFAULT_MAX_TABLE_CELLS,
    ) {
    }

    #[Override]
    public function read(string $source): Reading
    {
        InputTooLarge::check($source, $this->maxBytes);

        return Pipeline::read(new CreoleSyntax(), $source, $this->rawHtml, $this->normalizer, $this->links, $this->maxTableCells, $this->maxBytes);
    }
}
