<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;

final readonly class DrawStroke implements Operation
{
    public const string NAME = 'draw';

    public function __construct(
        public Stroke $stroke,
    ) {
    }

    public function requiredRole(): Role
    {
        return Role::Editor;
    }

    public function appliedTo(Scene $scene): Scene
    {
        return $scene->withStroke($this->stroke);
    }

    public function toArray(): array
    {
        return ['op' => self::NAME, 'stroke' => $this->stroke->toArray()];
    }
}
