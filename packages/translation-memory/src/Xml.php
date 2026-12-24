<?php

declare(strict_types=1);

namespace Phil\TranslationMemory;

use DOMDocument;
use DOMDocumentType;
use DOMElement;
use Phil\TranslationMemory\Exception\InvalidConfiguration;
use XMLReader;

/**
 * The XML of an exchange file read safely: a document type declaration refused before parsing, nothing fetched from
 * the network, no entity expanded, and the elements a reader walks.
 *
 * @internal
 */
final class Xml
{
    public const string XML_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';

    /** Enough for 100 000 indented entries: about 32 nodes each in TBX, 22 in TMX, blank texts included. */
    public const int MAX_NODES = 4_000_000;

    private function __construct()
    {
    }

    /**
     * @throws InvalidConfiguration when the most nodes a reader accepts is below 1
     */
    public static function checkMaxNodes(int $maxNodes): void
    {
        if ($maxNodes < 1) {
            throw InvalidConfiguration::because('A file may hold at least one XML node.');
        }
    }

    /**
     * Why a document is refused before its tree is built: more nodes, or more elements of one of the local names, than
     * allowed; `null` when it is within its bounds. The nodes are counted as a stream, holding no tree. A document that
     * is not well-formed is counted up to its error, and one whose document type is seen is left to `root()`.
     */
    public static function excess(string $xml, int $maxNodes, int $maxEntries = \PHP_INT_MAX, string $what = 'entries', string ...$names): ?string
    {
        if ('' === $xml || false !== stripos($xml, '<!DOCTYPE')) {
            return null;
        }

        $errors = libxml_use_internal_errors(true);
        $reader = XMLReader::fromString($xml, null, \LIBXML_NONET);
        $nodes = 0;
        $entries = 0;
        $excess = null;

        while (null === $excess && $reader->read()) {
            if (XMLReader::END_ELEMENT === $reader->nodeType) {
                continue;
            }

            $nodes += 1 + $reader->attributeCount;
            $entries += XMLReader::ELEMENT === $reader->nodeType && \in_array($reader->localName, $names, true) ? 1 : 0;
            $excess = match (true) {
                $entries > $maxEntries => \sprintf('a file holds at most %d %s.', $maxEntries, $what),
                $nodes > $maxNodes => \sprintf('a file holds at most %d XML nodes.', $maxNodes),
                default => null,
            };
        }

        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return $excess;
    }

    /**
     * The root element of a document; `null` when the text declares a document type or is not well-formed XML.
     */
    public static function root(string $xml): ?DOMElement
    {
        if ('' === $xml || false !== stripos($xml, '<!DOCTYPE')) {
            return null;
        }

        $document = new DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $document->loadXML($xml, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        return $document->doctype instanceof DOMDocumentType ? null : $document->documentElement;
    }

    /**
     * The child elements of an element with one of the local names, in order.
     *
     * @return list<DOMElement>
     */
    public static function children(DOMElement $parent, string ...$names): array
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && \in_array($child->localName, $names, true)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * The language of an element: its `xml:lang`, or its `lang` as older formats write it.
     */
    public static function language(DOMElement $element): string
    {
        $language = $element->getAttributeNS(self::XML_NAMESPACE, 'lang');

        return '' === $language ? $element->getAttribute('lang') : $language;
    }
}
