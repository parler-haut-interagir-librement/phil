<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use JsonException;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Stroke;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Node\Node;
use stdClass;

/**
 * Reads the operations participants send, as JSON: anything else than an operation within the limits is refused before
 * it reaches the board.
 */
final readonly class Operations
{
    /** An operation is flat; the deepest part is a field another application keeps on a card. */
    private const int DEPTH = 32;

    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function decode(string $json): Operation
    {
        if (\strlen($json) > $this->limits->maxOperationBytes) {
            throw InvalidWhiteboard::because(\sprintf('An operation has at most %d bytes.', $this->limits->maxOperationBytes));
        }

        try {
            // As objects, so that an empty object in a field of another application is kept as {}, not [].
            $data = json_decode($json, false, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidWhiteboard::because('An operation is JSON: '.$jsonException->getMessage());
        }

        return $this->fromArray($data);
    }

    /**
     * Reads an operation decoded from JSON, as an object or as an array with keys.
     *
     * @throws InvalidWhiteboard
     */
    public function fromArray(mixed $data): Operation
    {
        $fields = $this->fields($data, 'An operation');

        $operation = match ($fields['op'] ?? null) {
            DrawStroke::NAME => new DrawStroke(Stroke::fromArray($fields['stroke'] ?? null)),
            PlaceNode::NAME => new PlaceNode($this->node($fields['node'] ?? null)),
            UpdateNode::NAME => new UpdateNode($this->node($fields['node'] ?? null)),
            Connect::NAME => new Connect($this->edge($fields['edge'] ?? null)),
            UpdateEdge::NAME => new UpdateEdge($this->edge($fields['edge'] ?? null)),
            Move::NAME => new Move($this->ids($fields['ids'] ?? null), $this->offset($fields['dx'] ?? null), $this->offset($fields['dy'] ?? null)),
            Erase::NAME => new Erase($this->ids($fields['ids'] ?? null)),
            Restack::NAME => new Restack($this->id($fields['id'] ?? null), match ($fields['to'] ?? null) {
                'front' => true,
                'back' => false,
                default => throw InvalidWhiteboard::because('A restack goes to "front" or "back".'),
            }),
            Clear::NAME => new Clear(),
            default => throw InvalidWhiteboard::because('An operation is one of draw, place, update-node, connect, update-edge, move, erase, restack and clear.'),
        };

        match (true) {
            $operation instanceof DrawStroke => $this->limits->checkStroke($operation->stroke),
            $operation instanceof PlaceNode, $operation instanceof UpdateNode => $this->limits->checkNode($operation->node),
            $operation instanceof Connect, $operation instanceof UpdateEdge => $this->limits->checkEdge($operation->edge),
            default => null,
        };

        return $operation;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function fields(mixed $data, string $what): array
    {
        if ($data instanceof stdClass) {
            return (array) $data;
        }

        if (!\is_array($data)) {
            throw InvalidWhiteboard::because($what.' is an object.');
        }

        return $data;
    }

    private function node(mixed $data): Node
    {
        try {
            return Canvas::fromArray(['nodes' => [$data]])->nodes[0];
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    /**
     * An edge is read in a canvas that holds its two ends, which the board checks when the edge is applied.
     */
    private function edge(mixed $data): Edge
    {
        $fields = $this->fields($data, 'An edge');
        $ends = array_unique(array_filter(
            [$fields['fromNode'] ?? null, $fields['toNode'] ?? null],
            static fn (mixed $end): bool => \is_string($end) && '' !== $end,
        ));

        try {
            return Canvas::fromArray([
                'nodes' => array_map(static fn (string $end): array => ['id' => $end, 'type' => 'text', 'text' => '', 'x' => 0, 'y' => 0, 'width' => 0, 'height' => 0], array_values($ends)),
                'edges' => [$data],
            ])->edges[0];
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $ids): array
    {
        if (!\is_array($ids) || !array_is_list($ids) || \count($ids) > $this->limits->maxElements) {
            throw InvalidWhiteboard::because(\sprintf('The ids of an operation are a list of at most %d strings.', $this->limits->maxElements));
        }

        return array_map($this->id(...), $ids);
    }

    private function id(mixed $id): string
    {
        if (!\is_string($id) || '' === $id) {
            throw InvalidWhiteboard::because('An id is a string that is not empty.');
        }

        return $id;
    }

    /**
     * Twice the largest coordinate, so that an element at one edge of the board can reach the other, and no move
     * overflows an integer.
     */
    private function offset(mixed $offset): int
    {
        if (!\is_int($offset) || abs($offset) > 2 * $this->limits->maxCoordinate) {
            throw InvalidWhiteboard::because(\sprintf('A move is an integer of at most %d units.', 2 * $this->limits->maxCoordinate));
        }

        return $offset;
    }
}
