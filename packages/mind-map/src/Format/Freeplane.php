<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Dom\Element;
use Dom\XMLDocument;
use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Random\Randomizer;

/**
 * The `.mm` files of Freeplane, which FreeMind wrote before it: `<map>` holding one root `<node>`, each node with its
 * `TEXT`, its `ID` and `FOLDED`. What a node carries besides — icons, styles, notes, attributes, links, clouds — is
 * not read; a node whose text is rich takes the plain text of its HTML.
 */
final class Freeplane
{
    /** Freeplane opens a map of an older version without a word; one of a newer version makes it warn. */
    private const string VERSION = 'freeplane 1.9.13';

    /** The elements of rich text that end a line: a space after each, so that their texts do not run together. */
    private const array BREAKS = ['p', 'div', 'br', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr', 'td', 'th'];

    /**
     * Reads the map, keeping each node's id when it is valid and free.
     *
     * @param Randomizer|null $randomizer draws the ids a node lacks; a seeded one makes those of a test foreseeable
     *
     * @throws InvalidMindMap when the text is not a map with one root node, or a node has no text
     */
    public static function decode(string $mm, ?Randomizer $randomizer = null): MindMap
    {
        $map = Xml::parse($mm, 'map');
        $nodes = Xml::children($map, 'node');

        if (1 !== \count($nodes)) {
            throw InvalidMindMap::because('a Freeplane map holds one root <node>');
        }

        return Draft::mindMap([self::draft($nodes[0], 'node', new TopicBudget())], null, $randomizer);
    }

    public static function encode(MindMap $map): string
    {
        [$document, $root] = Xml::create('map');
        $root->setAttribute('version', self::VERSION);
        $root->append(self::node($map->root, $document));

        // Freeplane writes its maps without an XML declaration.
        return $document->saveXml($root)."\n";
    }

    private static function draft(Element $node, string $path, TopicBudget $budget): Draft
    {
        $draft = new Draft(self::text($node), $path, $budget, $node->getAttribute('ID'), 'true' === $node->getAttribute('FOLDED'));

        foreach (Xml::children($node, 'node') as $index => $child) {
            $draft->children[] = self::draft($child, \sprintf('%s.node[%d]', $path, $index), $budget);
        }

        return $draft;
    }

    /**
     * The `TEXT` attribute; else the rich text of the node, the `richcontent` of type `NODE` (FreeMind left the type
     * out), its HTML body read as plain text; else the `LOCALIZED_TEXT` key Freeplane gives its default texts.
     */
    private static function text(Element $node): string
    {
        $text = $node->getAttribute('TEXT');

        if (null !== $text) {
            return $text;
        }

        foreach (Xml::children($node, 'richcontent') as $rich) {
            if ('NODE' === ($rich->getAttribute('TYPE') ?? 'NODE')) {
                // The body only: the head holds the style sheet, which is no text of the node.
                $body = $rich->getElementsByTagName('body')->item(0) ?? $rich;

                foreach (self::BREAKS as $tag) {
                    foreach ($body->getElementsByTagName($tag) as $break) {
                        $break->append(' ');
                    }
                }

                return $body->textContent ?? '';
            }
        }

        return $node->getAttribute('LOCALIZED_TEXT') ?? '';
    }

    private static function node(Topic $topic, XMLDocument $document): Element
    {
        $node = $document->createElement('node');
        $node->setAttribute('TEXT', $topic->text);
        $node->setAttribute('ID', $topic->id);

        if ($topic->folded && !$topic->isLeaf()) {
            $node->setAttribute('FOLDED', 'true');
        }

        foreach ($topic->children as $child) {
            $node->append(self::node($child, $document));
        }

        return $node;
    }
}
