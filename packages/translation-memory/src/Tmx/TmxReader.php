<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Tmx;

use DOMElement;
use DOMNode;
use DOMText;
use Phil\TranslationMemory\Exception\InvalidConfiguration;
use Phil\TranslationMemory\Exception\InvalidLanguage;
use Phil\TranslationMemory\Exception\InvalidTmx;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\MemoryUnit;
use Phil\TranslationMemory\Memory\Reliability;
use Phil\TranslationMemory\Text;
use Phil\TranslationMemory\Xliff\InlineCodes;
use Phil\TranslationMemory\Xml;

/**
 * Reads a TMX file — 1.4b, and 1.1 to 1.3 as far as they agree — into translation units.
 *
 * A file that declares a document type is refused before it is parsed, and nothing is fetched from the network. The
 * source of each `<tu>` is the `<tuv>` of its `srclang`, or of the header's; with `*all*`, the first `<tuv>`. Every
 * other `<tuv>` gives a unit from that source into its language. Inline codes come back as the HTML they hold —
 * `<bpt>`, `<ept>`, `<ph>` and `<it>` —, `<hi>` and `<sub>` keep their words, and text is escaped back as inline HTML.
 * A `<tuv>` without words, or a `<tu>` without its source, is left out; a `x-origin` property is the unit's origin, a
 * `x-context` one its context.
 */
final readonly class TmxReader
{
    /** The most `<tu>` elements a file holds, and the most units they give. */
    public const int MAX_UNITS = 100_000;

    /** The most `<tuv>` elements, languages, a `<tu>` holds. */
    public const int MAX_VARIANTS = 500;

    /**
     * @param int $maxNodes the most XML nodes a file holds — elements, attributes, texts, blank ones included —, counted
     *                      before its tree is built
     *
     * @throws InvalidConfiguration when it is below 1
     */
    public function __construct(
        private int $maxNodes = Xml::MAX_NODES,
    ) {
        Xml::checkMaxNodes($maxNodes);
    }

    /**
     * @param ?Reliability $reliability how far the translations of this file are trusted, given to each unit; null for
     *                                  unknown, which loses no score
     *
     * @return list<MemoryUnit>
     *
     * @throws InvalidTmx when the text is not well-formed XML, declares a document type, is not TMX with a source
     *                    language, holds a language tag that is not one, or more units, languages or nodes than the limits
     *                    allow
     */
    public function read(string $xml, ?Reliability $reliability = Reliability::Imported): array
    {
        $excess = Xml::excess($xml, $this->maxNodes, self::MAX_UNITS, 'units', 'tu');

        if (null !== $excess) {
            throw InvalidTmx::because($excess);
        }

        $root = Xml::root($xml);

        if (!$root instanceof DOMElement || 'tmx' !== $root->localName) {
            throw InvalidTmx::because('the text is not well-formed XML with a <tmx> root and no document type.');
        }

        $header = Xml::children($root, 'header')[0] ?? null;
        $body = Xml::children($root, 'body')[0] ?? null;

        if (!$header instanceof DOMElement || !$body instanceof DOMElement) {
            throw InvalidTmx::because('a TMX file holds a <header> and a <body>.');
        }

        try {
            $units = [];

            foreach (Xml::children($body, 'tu') as $tu) {
                array_push($units, ...$this->unit($tu, '' === $tu->getAttribute('srclang') ? $header->getAttribute('srclang') : $tu->getAttribute('srclang'), $reliability));

                if (\count($units) > self::MAX_UNITS) {
                    throw InvalidTmx::because(\sprintf('a file gives at most %d units, one for each language of each <tu>.', self::MAX_UNITS));
                }
            }

            return $units;
        } catch (InvalidLanguage $invalidLanguage) {
            throw InvalidTmx::because($invalidLanguage->getMessage());
        }
    }

    /**
     * @return list<MemoryUnit>
     */
    private function unit(DOMElement $tu, string $sourceLanguage, ?Reliability $reliability): array
    {
        $tuvs = Xml::children($tu, 'tuv');

        if (\count($tuvs) > self::MAX_VARIANTS) {
            throw InvalidTmx::because(\sprintf('a <tu> holds at most %d languages.', self::MAX_VARIANTS));
        }

        $variants = [];

        foreach ($tuvs as $tuv) {
            $seg = Xml::children($tuv, 'seg')[0] ?? null;
            $variants[] = [LanguageTag::of(Xml::language($tuv)), $seg instanceof DOMElement ? $this->content($seg) : ''];
        }

        if ([] === $variants) {
            return [];
        }

        $wanted = '*all*' === $sourceLanguage ? $variants[0][0] : LanguageTag::of($sourceLanguage);
        $source = null;

        foreach ($variants as $index => [$language]) {
            if ($language->equals($wanted)) {
                $source = $index;

                break;
            }
        }

        if (null === $source || !Text::hasWords($variants[$source][1])) {
            return [];
        }

        $origin = null;
        $context = null;

        foreach (Xml::children($tu, 'prop') as $prop) {
            $type = $prop->getAttribute('type');
            $origin = TmxWriter::ORIGIN === $type ? $prop->textContent : $origin;
            $context = TmxWriter::CONTEXT === $type && '' !== $prop->textContent ? $prop->textContent : $context;
        }

        [$sourceTag, $sourceText] = $variants[$source];
        $units = [];
        $unit = null;

        foreach ($variants as $index => [$language, $text]) {
            if ($index !== $source && Text::hasWords($text)) {
                // The source is read once: its fingerprint and its plain text are those of every language.
                $unit = $unit?->translatedInto($language, $text) ?? new MemoryUnit($sourceTag, $language, $sourceText, $text, $origin, $context, $reliability);
                $units[] = $unit;
            }
        }

        return $units;
    }

    private function content(DOMNode $node): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $html .= InlineCodes::encode($child->data);
            } elseif ($child instanceof DOMElement) {
                $html .= match ($child->localName) {
                    'bpt', 'ept', 'ph', 'it' => $child->textContent,
                    default => $this->content($child),
                };
            }
        }

        return $html;
    }
}
