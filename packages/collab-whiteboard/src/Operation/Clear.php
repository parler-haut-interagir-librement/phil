<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;

/**
 * Empties the board: only a facilitator may, since every participant's work goes with it.
 */
final readonly class Clear implements Operation
{
    public const string NAME = 'clear';

    public function requiredRole(): Role
    {
        return Role::Facilitator;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $scene->cleared();
    }

    public function toArray(): array
    {
        return ['op' => self::NAME];
    }
}
