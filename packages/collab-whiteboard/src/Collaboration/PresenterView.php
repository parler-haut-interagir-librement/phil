<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * The view a facilitator leads the others to, once or continuously, or the end of following.
 */
final readonly class PresenterView
{
    public function __construct(
        public string $boardId,
        public string $participantId,
        public Viewport $viewport,
        public FollowMode $mode,
    ) {
    }

    /**
     * @return array{type: 'view', by: string, follow: string, x: int, y: int, width: int, height: int}
     */
    public function toArray(): array
    {
        $area = $this->viewport->area;

        return ['type' => 'view', 'by' => $this->participantId, 'follow' => $this->mode->value, 'x' => $area->x, 'y' => $area->y, 'width' => $area->width, 'height' => $area->height];
    }
}
