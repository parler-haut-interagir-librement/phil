<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;

/**
 * Brings a card or a stroke in front of the others of its layer, or sends it behind them.
 */
final readonly class Restack implements Operation
{
    public const string NAME = 'restack';

    public function __construct(
        public string $id,
        public bool $toFront,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $this->toFront ? $scene->broughtToFront($this->id) : $scene->sentToBack($this->id);
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'id' => $this->id, 'to' => $this->toFront ? 'front' : 'back'];
    }
}
