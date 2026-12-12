<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * Puts an edge in place of the one with its id: its label, its ends, its color.
 */
final readonly class UpdateEdge implements Operation
{
    public const string NAME = 'update-edge';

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
            return $scene->withCanvas($scene->canvas->replacingEdge($this->edge));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'edge' => $this->edge->toArray()];
    }
}
