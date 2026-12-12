<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

enum StrokeKind: string
{
    /** Every point the pen went through. */
    case Freehand = 'freehand';
    /** From the first point to the second. */
    case Line = 'line';
    /** A line with an arrowhead at its second point. */
    case Arrow = 'arrow';
    /** The rectangle whose opposite corners are the two points. */
    case Rectangle = 'rectangle';
    /** The ellipse inscribed in that rectangle. */
    case Ellipse = 'ellipse';

    public function takesTwoPoints(): bool
    {
        return self::Freehand !== $this;
    }
}
