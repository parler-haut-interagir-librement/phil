<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * Where a node lies, in canvas pixels; y grows downwards.
 */
final readonly class Rectangle
{
    /**
     * @throws InvalidCanvas when the width or the height is negative
     */
    public function __construct(
        public int $x,
        public int $y,
        public int $width,
        public int $height,
    ) {
        if ($width < 0) {
            throw InvalidCanvas::at('width', 'a size is never negative');
        }

        if ($height < 0) {
            throw InvalidCanvas::at('height', 'a size is never negative');
        }
    }

    public function right(): int
    {
        return $this->x + $this->width;
    }

    public function bottom(): int
    {
        return $this->y + $this->height;
    }

    /**
     * Whether the other rectangle lies wholly inside this one, edges included: how a group holds its nodes.
     */
    public function contains(self $other): bool
    {
        return $other->x >= $this->x && $other->y >= $this->y
            && $other->right() <= $this->right() && $other->bottom() <= $this->bottom();
    }

    public function union(self $other): self
    {
        $x = min($this->x, $other->x);
        $y = min($this->y, $other->y);

        return new self($x, $y, max($this->right(), $other->right()) - $x, max($this->bottom(), $other->bottom()) - $y);
    }

    public function movedBy(int $dx, int $dy): self
    {
        return new self($this->x + $dx, $this->y + $dy, $this->width, $this->height);
    }
}
