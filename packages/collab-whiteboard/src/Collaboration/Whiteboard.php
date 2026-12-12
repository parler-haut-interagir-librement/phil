<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;

/**
 * A board as stored: its scene and its version, which every applied operation raises by one, so that a participant
 * who missed a change knows to load the board again.
 */
final readonly class Whiteboard
{
    /**
     * @throws InvalidWhiteboard when the id is empty or the version negative
     */
    public function __construct(
        public string $id,
        public Scene $scene = new Scene(),
        public int $version = 0,
    ) {
        if ('' === $id) {
            throw InvalidWhiteboard::because('A board has an id.');
        }

        if ($version < 0) {
            throw InvalidWhiteboard::because('The version of a board is never negative.');
        }
    }

    public function next(Scene $scene): self
    {
        return new self($this->id, $scene, $this->version + 1);
    }
}
