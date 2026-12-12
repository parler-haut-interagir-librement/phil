<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

/**
 * A point of the board, in the integer units of JSON Canvas.
 */
final readonly class Point
{
    public function __construct(
        public int $x,
        public int $y,
    ) {
    }

    public function movedBy(int $dx, int $dy): self
    {
        return new self($this->x + $dx, $this->y + $dy);
    }
}
