<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Rectangle;

/**
 * The part of the board a view shows. Each participant fits it to their own screen, so that the presenter's whole view
 * is seen whatever the size of the others' windows.
 */
final readonly class Viewport
{
    /**
     * @throws InvalidWhiteboard when the area is empty
     */
    public function __construct(
        public Rectangle $area,
    ) {
        if (0 === $area->width || 0 === $area->height) {
            throw InvalidWhiteboard::because('A view shows an area that is not empty.');
        }
    }
}
