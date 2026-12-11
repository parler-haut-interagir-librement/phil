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
 * Outlines in OPML 2.0 (https://opml.org/spec2.opml), the format outliners and mind map tools exchange. A topic is an
 * `<outline text>`; the folds travel in the head's `expansionState`. OPML has no ids: a map read gets fresh ones.
 */
final class Opml
{
    /**
     * Reads the body's outlines: its one top outline is the root; several become the children of a root named by the
     * head's title. With an `expansionState`, a topic it does not expand is folded; without one, none is.
     *
     * @param Randomizer|null $randomizer draws the ids; a seeded one makes those of a test foreseeable
     *
     * @throws InvalidMindMap when the text is not OPML, an outline has no text, or several top outlines lack a title
     */
    public static function decode(string $opml, ?Randomizer $randomizer = null): MindMap
    {
        $document = Xml::parse($opml, 'opml');
        $head = Xml::children($document, 'head')[0] ?? null;
        $body = Xml::children($document, 'body')[0] ?? throw InvalidMindMap::because('an OPML file has a <body>');

        $tops = [];
        $budget = new TopicBudget();
        foreach (Xml::children($body, 'outline') as $index => $outline) {
            $tops[] = self::draft($outline, \sprintf('body.outline[%d]', $index), $budget);
        }

        $title = null;
        $expansion = null;

        if ($head instanceof Element) {
            $title = (Xml::children($head, 'title')[0] ?? null)?->textContent;
            $state = (Xml::children($head, 'expansionState')[0] ?? null)?->textContent;

            if (null !== $state) {
                $expansion = self::expansion($state);
            }
        }

        if (null !== $expansion) {
            $line = 0;
            self::fold($tops, $expansion, $line);
        }

        return Draft::mindMap($tops, 1 === \count($tops) ? null : $title, $randomizer);
    }

    /**
     * Writes the root as the body's one top outline, its text also the head's title, and the folds as the
     * `expansionState`.
     */
    public static function encode(MindMap $map): string
    {
        [$document, $opml] = Xml::create('opml');
        $opml->setAttribute('version', '2.0');

        $head = $document->createElement('head');
        $opml->append($head);
        $title = $document->createElement('title');
        $title->textContent = $map->root->text;

        $head->append($title);

        $expanded = [];
        $line = 0;
        self::expanded($map->root, $expanded, $line);

        if (!$map->root->isLeaf()) {
            $state = $document->createElement('expansionState');
            $state->textContent = implode(',', $expanded);
            $head->append($state);
        }

        $body = $document->createElement('body');
        $opml->append($body);
        $body->append(self::outline($map->root, $document));

        return $document->saveXml()."\n";
    }

    private static function draft(Element $outline, string $path, TopicBudget $budget): Draft
    {
        $draft = new Draft($outline->getAttribute('text') ?? '', $path, $budget);

        foreach (Xml::children($outline, 'outline') as $index => $child) {
            $draft->children[] = self::draft($child, \sprintf('%s.outline[%d]', $path, $index), $budget);
        }

        return $draft;
    }

    /**
     * The line numbers of an expansion state, as keys; what is not a number is passed over.
     *
     * @return array<int, string>
     */
    private static function expansion(string $state): array
    {
        $lines = [];

        foreach (explode(',', $state) as $number) {
            // Trimmed, it ends with no line break: a plain $ anchors it.
            $number = trim($number);

            if (1 === preg_match('/^\d{1,9}$/', $number)) {
                $lines[(int) $number] = $number;
            }
        }

        return $lines;
    }

    /**
     * Folds what the expansion state leaves closed. Its numbers are lines of the outline as shown, counted from 0,
     * so the walk counts only the lines an expanded parent shows.
     *
     * @param list<Draft>        $drafts
     * @param array<int, string> $expansion the expanded lines, as keys
     */
    private static function fold(array $drafts, array $expansion, int &$line): void
    {
        foreach ($drafts as $draft) {
            $shown = $line++;

            if ([] === $draft->children) {
                continue;
            }

            $draft->folded = !isset($expansion[$shown]);

            if (!$draft->folded) {
                self::fold($draft->children, $expansion, $line);
            }
        }
    }

    /**
     * @param list<int> $expanded
     *
     * @param-out list<int> $expanded
     */
    private static function expanded(Topic $topic, array &$expanded, int &$line): void
    {
        $shown = $line++;

        if ($topic->isLeaf() || $topic->folded) {
            return;
        }

        $expanded[] = $shown;

        foreach ($topic->children as $child) {
            self::expanded($child, $expanded, $line);
        }
    }

    private static function outline(Topic $topic, XMLDocument $document): Element
    {
        $outline = $document->createElement('outline');
        $outline->setAttribute('text', $topic->text);

        foreach ($topic->children as $child) {
            $outline->append(self::outline($child, $document));
        }

        return $outline;
    }
}
