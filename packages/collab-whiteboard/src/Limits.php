<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Rectangle;

/**
 * The bounds of a board, checked on every file read and after every operation, so that no participant fills the
 * store, the hub or the other participants' browsers. The defaults hold a busy workshop board many times over.
 */
final readonly class Limits
{
    /**
     * @param int $maxElements       nodes, edges and strokes together
     * @param int $maxPoints         the points of every stroke together
     * @param int $maxStrokePoints   the points of one stroke
     * @param int $maxTextBytes      the UTF-8 bytes of one text, label, address or path
     * @param int $maxCoordinate     the largest distance from the origin of a coordinate, and the largest size
     * @param int $maxStrokeWidth    the widest pen
     * @param int $maxFileBytes      the bytes of a board written as JSON, and of a file read: a .canvas file, an SVG or
     *                               a PNG export
     * @param int $maxOperationBytes the bytes of an operation a participant sends
     *
     * @throws InvalidWhiteboard when a limit is under 1, or the largest coordinate so large that a move could
     *                           overflow an integer
     */
    public function __construct(
        public int $maxElements = 5_000,
        public int $maxPoints = 250_000,
        public int $maxStrokePoints = 5_000,
        public int $maxTextBytes = 20_000,
        public int $maxCoordinate = 10_000_000,
        public int $maxStrokeWidth = 64,
        public int $maxFileBytes = 16 * 1024 * 1024,
        public int $maxOperationBytes = 512 * 1024,
    ) {
        foreach (get_object_vars($this) as $name => $limit) {
            if ($limit < 1) {
                throw InvalidWhiteboard::because(\sprintf('The limit %s is at least 1.', $name));
            }
        }

        // A move goes up to twice the largest coordinate, onto a coordinate up to the largest.
        if ($maxCoordinate > intdiv(\PHP_INT_MAX, 4)) {
            throw InvalidWhiteboard::because(\sprintf('The largest coordinate is at most %d.', intdiv(\PHP_INT_MAX, 4)));
        }
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function check(Scene $scene): void
    {
        if ($scene->elementCount() > $this->maxElements) {
            throw InvalidWhiteboard::because(\sprintf('A board holds at most %d elements.', $this->maxElements));
        }

        foreach ($scene->canvas->nodes as $node) {
            $this->checkNode($node);
        }

        foreach ($scene->canvas->edges as $edge) {
            $this->checkEdge($edge);
        }

        $points = 0;
        foreach ($scene->strokes as $stroke) {
            $this->checkStroke($stroke);
            $points += \count($stroke->points);
        }

        if ($points > $this->maxPoints) {
            throw InvalidWhiteboard::because(\sprintf('The strokes of a board have at most %d points together.', $this->maxPoints));
        }

        // Fields of other applications ride along on nodes and edges unbounded by the checks above.
        $this->checkFile(WhiteboardFile::encode($scene, pretty: false));
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function checkNode(Node $node): void
    {
        $this->checkBox($node->box, $node->id);

        $this->checkText($node->id, ...match (true) {
            $node instanceof TextNode => [$node->text],
            $node instanceof LinkNode => [$node->url],
            $node instanceof FileNode => [$node->file, $node->subpath],
            $node instanceof GroupNode => [$node->label, $node->background],
            default => [],
        });
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function checkEdge(Edge $edge): void
    {
        $this->checkText($edge->id, $edge->label);
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function checkStroke(Stroke $stroke): void
    {
        if (\count($stroke->points) > $this->maxStrokePoints) {
            throw InvalidWhiteboard::because(\sprintf('The stroke "%s" has more than %d points.', $stroke->id, $this->maxStrokePoints));
        }

        if ($stroke->width > $this->maxStrokeWidth) {
            throw InvalidWhiteboard::because(\sprintf('The stroke "%s" is wider than %d units.', $stroke->id, $this->maxStrokeWidth));
        }

        foreach ($stroke->points as $point) {
            $this->checkCoordinate($point->x, $stroke->id);
            $this->checkCoordinate($point->y, $stroke->id);
        }
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function checkCoordinate(int $coordinate, string $id): void
    {
        if (abs($coordinate) > $this->maxCoordinate) {
            throw InvalidWhiteboard::because(\sprintf('"%s" lies more than %d units from the origin.', $id, $this->maxCoordinate));
        }
    }

    /**
     * @throws InvalidWhiteboard
     */
    public function checkFile(string $bytes): void
    {
        if (\strlen($bytes) > $this->maxFileBytes) {
            throw InvalidWhiteboard::because(\sprintf('A file of a board has at most %d bytes.', $this->maxFileBytes));
        }
    }

    private function checkBox(Rectangle $box, string $id): void
    {
        $this->checkCoordinate($box->x, $id);
        $this->checkCoordinate($box->y, $id);
        $this->checkCoordinate($box->width, $id);
        $this->checkCoordinate($box->height, $id);
    }

    private function checkText(string $id, ?string ...$texts): void
    {
        if (array_sum(array_map(static fn (?string $text): int => \strlen((string) $text), $texts)) > $this->maxTextBytes) {
            throw InvalidWhiteboard::because(\sprintf('A text of "%s" has more than %d bytes.', $id, $this->maxTextBytes));
        }
    }
}
