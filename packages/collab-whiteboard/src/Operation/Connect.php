<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * Joins two cards with an edge.
 */
final readonly class Connect implements Operation
{
    public const string NAME = 'connect';

    public function __construct(
        public Edge $edge,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        try {
            return $scene->withCanvas($scene->canvas->withEdge($this->edge));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'edge' => $this->edge->toArray()];
    }
}
