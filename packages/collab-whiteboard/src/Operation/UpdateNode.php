<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Node\Node;

/**
 * Puts a card in place of the one with its id, at its place in the stacking order: its text, its size, its color.
 */
final readonly class UpdateNode implements Operation
{
    public const string NAME = 'update-node';

    public function __construct(
        public Node $node,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        try {
            return $scene->withCanvas($scene->canvas->replacingNode($this->node));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'node' => $this->node->toArray()];
    }
}
