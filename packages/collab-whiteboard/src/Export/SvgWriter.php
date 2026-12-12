<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Export;

use Dom\Element;
use Dom\XMLDocument;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;

/**
 * Builds an SVG document element by element, every text and attribute escaped by the DOM.
 *
 * @internal
 */
final readonly class SvgWriter
{
    public const string NAMESPACE = 'http://www.w3.org/2000/svg';

    private XMLDocument $document;

    private Element $root;

    public function __construct()
    {
        $this->document = XMLDocument::createEmpty();
        $this->root = $this->document->createElementNS(self::NAMESPACE, 'svg');
    }

    public function root(): Element
    {
        return $this->root;
    }

    public function xml(): string
    {
        $xml = $this->document->saveXml($this->root);

        if (false === $xml) {
            throw InvalidWhiteboard::because('The board cannot be written as XML.');
        }

        return $xml;
    }

    /**
     * @param array<string, string> $attributes
     */
    public function child(Element $parent, string $name, array $attributes): Element
    {
        $element = $this->document->createElementNS(self::NAMESPACE, $name);
        $this->attributes($element, $attributes);
        $parent->append($element);

        return $element;
    }

    /**
     * @param array<string, string> $attributes
     */
    public function attributes(Element $element, array $attributes): void
    {
        foreach ($attributes as $name => $value) {
            $element->setAttribute($name, $value);
        }
    }
}
