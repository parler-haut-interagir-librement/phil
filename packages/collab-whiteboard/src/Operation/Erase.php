<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;

/**
 * Erases cards, edges and strokes, and the edges of the erased cards; an element already erased is passed over.
 */
final readonly class Erase implements Operation
{
    public const string NAME = 'erase';

    /**
     * @param list<string> $ids
     */
    public function __construct(
        public array $ids,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $scene->without(...$this->ids);
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'ids' => $this->ids];
    }
}
