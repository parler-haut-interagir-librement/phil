<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;

/**
 * Puts an imported scene in place of the board's, from a .canvas file or an export. The participants hear only that
 * the board was replaced, and load it again: a whole scene is too large to travel as one update.
 */
final readonly class ReplaceScene implements Operation
{
    public const string NAME = 'replace';

    public function __construct(
        public Scene $scene,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Facilitator;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $this->scene;
    }

    public function toArray(): array
    {
        return ['op' => self::NAME];
    }
}
