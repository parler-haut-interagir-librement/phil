<?php

declare(strict_types=1);

namespace Phil\Markup\Reader\Html;

use Dom\HTMLDocument;
use Dom\HTMLElement;
use Override;
use Phil\Markup\Contract\ExtractedElementStore;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\Markdown\InlineParser;
use Phil\Markup\Reader\Markdown\Resolver;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\RawNormalizer;
use Phil\Markup\Reader\Reading;
use Phil\SvgSanitizer\SvgSanitizer;
use Phil\Ujo\Document;
use Phil\Ujo\Html\LanguageTag;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Type\EmbedServices;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * HTML read into a UJO document: what a block editor renders — the HTML of `phil/ujo`, its `ujo-*` classes read back
 * into the blocks they came from —, what a paste brings — the styles of a word processor read as bold, italic,
 * underline and strikethrough —, and the HTML of older texts: paragraphs, headings, lists, quotes, figures, code,
 * rules, tables with their caption, spans and header cells, definition lists, details, alignment, and the inline
 * elements UJO keeps — abbreviations, passages in another language, ruby, formulas in MathML. A frame of a service the
 * `embed` block knows is one, a video and a sound are their blocks, a download link alone in its paragraph is an
 * attached file, and an inline SVG drawing, purified by `phil/svg-sanitizer`, is stored by the store of extracted
 * elements and shown as an image. The language of a block is its `language` tune, its `data-*` attributes its `data`
 * tune and the comments it holds its `note` tune. Scripts, styles and forms are left out, and the elements UJO has no
 * place for keep their text. The title, the language and the named `<meta>` of a whole page are its metadata.
 *
 * The relative addresses of links, images, files and players are resolved against the base of the page, its
 * `<base href>` or else its canonical address, so that they still lead to the site the page came from; without either,
 * they stay as written.
 *
 * What the reader does not keep — an element dropped, a frame of an unknown service, a link of a refused scheme or to
 * an anchor the page lacks, with the closest one it names, a drawing without a store — is listed in the reading's
 * losses.
 *
 * The source is parsed by the HTML5 parser of PHP, as a browser parses it, so that any text is a document: the reader
 * never throws, except `InputTooLarge` for a source longer than its `maxBytes`, refused before it is parsed, and
 * `InputTooComplex` for one whose tables hold more than `maxTableCells` cells, refused as they are read. The
 * document is normalized by `phil/ujo` before it is returned.
 */
final readonly class HtmlReader implements MarkupReader
{
    /**
     * @param int<1, max> $maxBytes      the longest source read, in bytes; a longer one is refused
     * @param int<1, max> $maxTableCells the most cells its tables hold, together; one with more is refused
     */
    public function __construct(
        private ?Normalizer $normalizer = null,
        private EmbedServices $services = new EmbedServices(),
        private ?ExtractedElementStore $store = null,
        private SvgSanitizer $sanitizer = new SvgSanitizer(),
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxTableCells = self::DEFAULT_MAX_TABLE_CELLS,
    ) {
    }

    #[Override]
    public function read(string $source): Reading
    {
        InputTooLarge::check($source, $this->maxBytes);
        $document = HTMLDocument::createFromString(str_replace("\0", "\u{FFFD}", $source), \LIBXML_NOERROR, 'UTF-8');
        $context = new Context(false, maxTableCells: $this->maxTableCells);
        $inline = new InlineParser($context);
        $body = $document->body;
        $blocks = $body instanceof HTMLElement ? new Walker($context, $document, $this->services, $this->store, $this->sanitizer, $this->base($document))->blocks($body, 0) : [];
        $normalizer = $this->normalizer ?? RawNormalizer::get();

        return new Reading($normalizer->normalize(new Document(new Resolver($context, $inline)->document($blocks))), $this->metadata($document), $context->losses);
    }

    /**
     * The address the relative addresses of the page are resolved against: its first `<base href>`, resolved against
     * its canonical address when relative, as `hast-util-to-mdast` takes it; else its canonical address,
     * `<link rel="canonical">`; none when neither is a web address.
     */
    private function base(HTMLDocument $document): ?Url
    {
        $canonical = $this->url($document->querySelector('link[rel~="canonical" i][href]')?->getAttribute('href') ?? '', null);
        $base = $document->querySelector('base[href]')?->getAttribute('href');

        return null === $base ? $canonical : $this->url($base, $canonical) ?? $canonical;
    }

    private function url(string $address, ?Url $base): ?Url
    {
        try {
            return $base?->resolve($address) ?? Url::fromString($address);
        } catch (InvalidUrl) {
            return null;
        }
    }

    /**
     * The title of the page, its language, `<html lang>`, and its `<meta name="…" content="…">`.
     *
     * @return array<string, string>
     */
    private function metadata(HTMLDocument $document): array
    {
        $metadata = '' === $document->title ? [] : ['title' => $document->title];
        $language = $document->documentElement?->getAttribute('lang') ?? '';

        if (LanguageTag::isValid($language)) {
            $metadata['language'] = $language;
        }

        foreach ($document->head->children ?? [] as $element) {
            $name = strtolower($element->getAttribute('name') ?? '');

            if ('meta' === $element->localName && '' !== $name) {
                $metadata[$name] = $element->getAttribute('content') ?? '';
            }
        }

        return $metadata;
    }
}
