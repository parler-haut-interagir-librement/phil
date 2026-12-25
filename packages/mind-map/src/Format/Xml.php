<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Dom\DocumentType;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;
use LibXMLError;
use Phil\MindMap\Exception\InvalidMindMap;

/**
 * The XML of OPML and Freeplane files, read without a document type: no entity is declared, so none expands and no
 * external file is fetched.
 *
 * @internal
 */
final class Xml
{
    /**
     * @throws InvalidMindMap when the text is not well-formed XML, declares a document type, or has another root
     */
    public static function parse(string $xml, string $root): Element
    {
        if ('' === trim(Input::check($xml))) {
            throw InvalidMindMap::because('it is empty');
        }

        if (false !== stripos($xml, '<!DOCTYPE')) {
            throw InvalidMindMap::because('a document type declaration is refused');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = XMLDocument::createFromString($xml, \LIBXML_NONET);
        } catch (DOMException $domException) {
            $error = libxml_get_last_error();

            throw InvalidMindMap::because(\sprintf('it is not well-formed XML (%s)', trim($error instanceof LibXMLError ? $error->message : $domException->getMessage())));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        if ($document->doctype instanceof DocumentType) {
            throw InvalidMindMap::because('a document type declaration is refused');
        }

        $element = $document->documentElement;

        if (!$element instanceof Element || $root !== $element->localName) {
            throw InvalidMindMap::because(\sprintf('its root element is not <%s>', $root));
        }

        return $element;
    }

    /**
     * @return list<Element> the child elements of that name, in their order
     */
    public static function children(Element $parent, string $name): array
    {
        $children = [];

        foreach ($parent->children as $child) {
            if ($name === $child->localName) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * A new document, indented, and its root element.
     *
     * @return array{XMLDocument, Element}
     */
    public static function create(string $root): array
    {
        $document = XMLDocument::createEmpty();
        $document->formatOutput = true;

        $element = $document->createElement($root);
        $document->append($element);

        return [$document, $element];
    }
}
