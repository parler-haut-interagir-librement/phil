<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Rectangle;
use Random\Randomizer;

/**
 * What a board shows: the cards and connections of a JSON Canvas, and the ink drawn over them. The strokes are drawn
 * above every card, the first at the back; their ids are unique among the nodes, the edges and the strokes together.
 */
final readonly class Scene
{
    /** The canvas field that keeps the ink, which Obsidian and other readers of JSON Canvas pass over. */
    public const string STROKES_FIELD = 'collab-whiteboard:strokes';

    /**
     * @param list<Stroke> $strokes
     *
     * @throws InvalidWhiteboard when a stroke's id is taken by a node, an edge or another stroke
     */
    public function __construct(
        public Canvas $canvas = new Canvas(),
        public array $strokes = [],
    ) {
        $taken = array_flip([
            ...array_map(static fn (Node $node): string => $node->id, $canvas->nodes),
            ...array_map(static fn (Edge $edge): string => $edge->id, $canvas->edges),
        ]);

        foreach ($strokes as $stroke) {
            if (isset($taken[$stroke->id])) {
                throw InvalidWhiteboard::because(\sprintf('The id "%s" is already taken.', $stroke->id));
            }
            $taken[$stroke->id] = $stroke->id;
        }
    }

    /**
     * Reads the ink kept in a canvas's own field; a canvas without it is a scene without ink.
     *
     * @throws InvalidWhiteboard
     */
    public static function fromCanvas(Canvas $canvas): self
    {
        $strokes = $canvas->extra[self::STROKES_FIELD] ?? [];

        if (!\is_array($strokes) || !array_is_list($strokes)) {
            throw InvalidWhiteboard::because(\sprintf('The field "%s" is a list of strokes.', self::STROKES_FIELD));
        }

        return new self($canvas->withoutExtra(self::STROKES_FIELD), array_map(Stroke::fromArray(...), $strokes));
    }

    /**
     * The canvas with the ink in its own field, left out when there is none, so that a file Obsidian wrote comes back
     * unchanged.
     */
    public function toCanvas(): Canvas
    {
        if ([] === $this->strokes) {
            return $this->canvas;
        }

        try {
            return $this->canvas->withExtra(self::STROKES_FIELD, array_map(static fn (Stroke $stroke): array => $stroke->toArray(), $this->strokes));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    public function stroke(string $id): ?Stroke
    {
        return array_find($this->strokes, static fn (Stroke $stroke): bool => $id === $stroke->id);
    }

    public function has(string $id): bool
    {
        return $this->stroke($id) instanceof Stroke || $this->canvas->node($id) instanceof Node || $this->canvas->edge($id) instanceof Edge;
    }

    /**
     * An id nothing on the board has: 16 hex digits, as Obsidian writes them.
     *
     * @param Randomizer|null $randomizer a secure one by default; a seeded one makes the ids of a test foreseeable
     */
    public function freshId(?Randomizer $randomizer = null): string
    {
        do {
            $id = $this->canvas->freshId($randomizer);
        } while ($this->stroke($id) instanceof Stroke);

        return $id;
    }

    public function elementCount(): int
    {
        return \count($this->canvas->nodes) + \count($this->canvas->edges) + \count($this->strokes);
    }

    public function pointCount(): int
    {
        return array_sum(array_map(static fn (Stroke $stroke): int => \count($stroke->points), $this->strokes));
    }

    /**
     * The smallest rectangle that holds every card and every stroke, or null for an empty board.
     */
    public function bounds(): ?Rectangle
    {
        return array_reduce(
            $this->strokes,
            static fn (?Rectangle $bounds, Stroke $stroke): Rectangle => $bounds?->union($stroke->box()) ?? $stroke->box(),
            $this->canvas->bounds(),
        );
    }

    /**
     * Adds a stroke in front of the others.
     *
     * @throws InvalidWhiteboard when its id is taken
     */
    public function withStroke(Stroke $stroke): self
    {
        return new self($this->canvas, [...$this->strokes, $stroke]);
    }

    public function withCanvas(Canvas $canvas): self
    {
        return new self($canvas, $this->strokes);
    }

    /**
     * Removes the nodes, edges and strokes named, and the edges that touch a removed node; an unknown id changes
     * nothing, so that two participants erasing the same thing both succeed.
     */
    public function without(string ...$ids): self
    {
        $gone = array_flip($ids);

        return new self(
            new Canvas(
                array_values(array_filter($this->canvas->nodes, static fn (Node $node): bool => !isset($gone[$node->id]))),
                array_values(array_filter(
                    $this->canvas->edges,
                    static fn (Edge $edge): bool => !isset($gone[$edge->id]) && !isset($gone[$edge->fromNode]) && !isset($gone[$edge->toNode]),
                )),
                $this->canvas->extra,
            ),
            array_values(array_filter($this->strokes, static fn (Stroke $stroke): bool => !isset($gone[$stroke->id]))),
        );
    }

    /**
     * Moves the nodes and strokes named; the edges follow their nodes, and an unknown id changes nothing.
     */
    public function movedBy(int $dx, int $dy, string ...$ids): self
    {
        $moving = array_flip($ids);

        return new self(
            new Canvas(
                array_map(static fn (Node $node): Node => isset($moving[$node->id]) ? $node->movedBy($dx, $dy) : $node, $this->canvas->nodes),
                $this->canvas->edges,
                $this->canvas->extra,
            ),
            array_map(static fn (Stroke $stroke): Stroke => isset($moving[$stroke->id]) ? $stroke->movedBy($dx, $dy) : $stroke, $this->strokes),
        );
    }

    /**
     * Moves a node or a stroke in front of the others of its layer; an unknown id changes nothing.
     */
    public function broughtToFront(string $id): self
    {
        $stroke = $this->stroke($id);

        if ($stroke instanceof Stroke) {
            return new self($this->canvas, [...array_filter($this->strokes, static fn (Stroke $other): bool => $other !== $stroke), $stroke]);
        }

        return new self($this->canvas->bringToFront($id), $this->strokes);
    }

    /**
     * Moves a node or a stroke behind the others of its layer; an unknown id changes nothing.
     */
    public function sentToBack(string $id): self
    {
        $stroke = $this->stroke($id);

        if ($stroke instanceof Stroke) {
            return new self($this->canvas, [$stroke, ...array_filter($this->strokes, static fn (Stroke $other): bool => $other !== $stroke)]);
        }

        return new self($this->canvas->sendToBack($id), $this->strokes);
    }

    /**
     * Empties the board; the canvas keeps the fields of other applications.
     */
    public function cleared(): self
    {
        return new self(new Canvas(extra: $this->canvas->extra));
    }
}
