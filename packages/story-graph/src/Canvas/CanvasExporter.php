<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Canvas;

use Phil\StoryGraph\Story;

/**
 * The map of a story as a JSON Canvas 1.0 document, to look at its shape in a canvas editor: one text node per node of
 * the story, one edge per choice, labelled with the choice.
 *
 * Nodes are laid out in columns by their distance from the start, nodes no choice reaches in a last column; the
 * start is green (preset `4`), endings purple (preset `6`). A node shows its title, or its identifier, and an ending
 * its outcome; bodies are not copied. Canvas identifiers are `n1`, `n2`… and `e1`, `e2`… in the order of the story,
 * so one story always gives the same document.
 */
final readonly class CanvasExporter
{
    public const int WIDTH = 260;

    public const int HEIGHT = 120;

    public const int COLUMN = 360;

    public const int ROW = 180;

    /**
     * @return array{nodes: list<array<string, int|string>>, edges: list<array<string, string>>}
     */
    public function toArray(Story $story): array
    {
        $positions = [];

        foreach ($story->nodes as $position => $node) {
            $positions[$node->id] = $position;
        }

        $depth = array_fill(0, \count($story->nodes), -1);
        $start = $positions[$story->start];
        $depth[$start] = 0;
        $queue = [$start];

        for ($head = 0; $head < \count($queue); ++$head) {
            $current = $queue[$head];

            foreach ($story->nodes[$current]->choices as $choice) {
                $next = $positions[$choice->target];

                if (-1 === $depth[$next]) {
                    $depth[$next] = $depth[$current] + 1;
                    $queue[] = $next;
                }
            }
        }

        $last = max($depth) + 1;
        $rows = [];
        $nodes = [];

        foreach ($story->nodes as $position => $node) {
            $column = -1 === $depth[$position] ? $last : $depth[$position];
            $row = $rows[$column] ?? 0;
            $rows[$column] = $row + 1;
            $text = $node->title ?? $node->id;

            if (null !== $node->outcome) {
                $text .= "\n\n".$node->outcome;
            }

            $canvas = [
                'id' => 'n'.($position + 1),
                'type' => 'text',
                'x' => $column * self::COLUMN,
                'y' => $row * self::ROW,
                'width' => self::WIDTH,
                'height' => self::HEIGHT,
                'text' => $text,
            ];

            if ($position === $start) {
                $canvas['color'] = '4';
            } elseif ($node->isEnding()) {
                $canvas['color'] = '6';
            }

            $nodes[] = $canvas;
        }

        $edges = [];

        foreach ($story->nodes as $position => $node) {
            foreach ($node->choices as $choice) {
                $edges[] = [
                    'id' => 'e'.(\count($edges) + 1),
                    'fromNode' => 'n'.($position + 1),
                    'fromSide' => 'right',
                    'toNode' => 'n'.($positions[$choice->target] + 1),
                    'toSide' => 'left',
                    'label' => $choice->label,
                ];
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    public function toJson(Story $story): string
    {
        return json_encode($this->toArray($story), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
