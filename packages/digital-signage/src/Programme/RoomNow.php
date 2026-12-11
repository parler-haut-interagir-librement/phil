<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Programme;

/**
 * What a room holds now and what comes next in it.
 */
final readonly class RoomNow
{
    public function __construct(
        public string $room,
        public ?Talk $current,
        public ?Talk $next,
    ) {
    }

    /**
     * @return array{room: string, current: ?array<string, mixed>, next: ?array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'room' => $this->room,
            'current' => $this->current?->toArray(),
            'next' => $this->next?->toArray(),
        ];
    }
}
