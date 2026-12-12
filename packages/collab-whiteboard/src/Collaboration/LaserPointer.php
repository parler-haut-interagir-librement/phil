<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Point;

/**
 * Where a participant points: shown to the others for a moment, never stored.
 */
final readonly class LaserPointer
{
    public function __construct(
        public string $boardId,
        public string $participantId,
        public Point $at,
    ) {
    }

    /**
     * @return array{type: 'laser', by: string, x: int, y: int}
     */
    public function toArray(): array
    {
        return ['type' => 'laser', 'by' => $this->participantId, 'x' => $this->at->x, 'y' => $this->at->y];
    }
}
