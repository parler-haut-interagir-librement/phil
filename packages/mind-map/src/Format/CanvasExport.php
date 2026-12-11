<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Rectangle;
use Phil\JsonCanvas\Side;
use Phil\MindMap\FreshId;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Random\Randomizer;

/**
 * A mind map laid out as a JSON Canvas, for Obsidian and the PHIL whiteboards: the root on the left, each level a
 * column to its right, each topic a text node centred on its children, joined to its parent by a line without an
 * arrow. A node keeps its topic's id; a folded topic's node carries the extension `mind-map:folded`.
 */
final class CanvasExport
{
    public const string FOLDED = 'mind-map:folded';

    private const int WIDTH = 260;

    private const int COLUMN_GAP = 100;

    private const int ROW_GAP = 20;

    /** About the characters of 16-pixel text a line of a node of this width shows, to size the node to its text. */
    private const int LINE_CHARACTERS = 28;

    private const int LINE_HEIGHT = 24;

    private const int PADDING = 36;

    /**
     * @param Randomizer|null $randomizer draws the edges' ids; a seeded one makes those of a test foreseeable
     */
    public static function toCanvas(MindMap $map, ?Randomizer $randomizer = null): Canvas
    {
        $heights = [];
        self::measure($map->root, $heights);

        $nodes = [];
        $edges = [];
        $taken = array_flip(array_map(static fn (Topic $topic): string => $topic->id, $map->topics()));
        self::place($map->root, 0, 0, $heights, $nodes, $edges, $taken, $randomizer ?? new Randomizer());

        return new Canvas($nodes, $edges);
    }

    private static function height(Topic $topic): int
    {
        return self::PADDING + self::LINE_HEIGHT * (int) ceil(mb_strlen($topic->text) / self::LINE_CHARACTERS);
    }

    /**
     * The height of the band each subtree takes: its topic's, or its children's stacked, whichever is taller.
     *
     * @param array<string, int> $heights
     *
     * @param-out array<string, int> $heights
     */
    private static function measure(Topic $topic, array &$heights): int
    {
        $children = 0;

        foreach ($topic->children as $child) {
            $children += self::measure($child, $heights) + self::ROW_GAP;
        }

        return $heights[$topic->id] = max(self::height($topic), $children - self::ROW_GAP);
    }

    /**
     * @param array<string, int>        $heights
     * @param list<TextNode>            $nodes
     * @param list<Edge>                $edges
     * @param array<string, int|string> $taken   the ids of topics and edges, which a new edge's id must avoid
     *
     * @param-out list<TextNode> $nodes
     * @param-out list<Edge> $edges
     * @param-out array<string, int|string> $taken
     */
    private static function place(Topic $topic, int $column, int $top, array $heights, array &$nodes, array &$edges, array &$taken, Randomizer $randomizer): void
    {
        $band = $heights[$topic->id];
        $height = self::height($topic);
        $node = new TextNode($topic->id, new Rectangle($column * (self::WIDTH + self::COLUMN_GAP), $top + intdiv($band - $height, 2), self::WIDTH, $height), MarkdownOutline::escape($topic->text));
        $nodes[] = $topic->folded ? $node->withExtra(self::FOLDED, true) : $node;

        $children = array_sum(array_map(static fn (Topic $child): int => $heights[$child->id] + self::ROW_GAP, $topic->children)) - self::ROW_GAP;
        $cursor = $top + intdiv($band - $children, 2);

        foreach ($topic->children as $child) {
            $id = FreshId::draw($randomizer, $taken);
            $taken[$id] = $child->id;

            $edges[] = new Edge($id, $topic->id, $child->id, Side::Right, Side::Left, toEnd: EdgeEnd::None);
            self::place($child, $column + 1, $cursor, $heights, $nodes, $edges, $taken, $randomizer);
            $cursor += $heights[$child->id] + self::ROW_GAP;
        }
    }
}
