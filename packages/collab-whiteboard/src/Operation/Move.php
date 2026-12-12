<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;

/**
 * Moves cards and strokes together; the edges follow their cards, and an element already erased is passed over.
 */
final readonly class Move implements Operation
{
    public const string NAME = 'move';

    /**
     * @param list<string> $ids
     */
    public function __construct(
        public array $ids,
        public int $dx,
        public int $dy,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $scene->movedBy($this->dx, $this->dy, ...$this->ids);
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'ids' => $this->ids, 'dx' => $this->dx, 'dy' => $this->dy];
    }
}
