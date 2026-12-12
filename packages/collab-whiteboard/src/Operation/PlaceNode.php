<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Node\Node;

/**
 * Adds a card in front of the others: a text, a link, a file or a group.
 */
final readonly class PlaceNode implements Operation
{
    public const string NAME = 'place';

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
            return $scene->withCanvas($scene->canvas->withNode($this->node));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'node' => $this->node->toArray()];
    }
}
