<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Planning;

/**
 * The time a room is taken, each minute counted once however many engagements share it, and each engagement's own.
 */
final readonly class RoomTime
{
    /**
     * @param array<string, int> $engagements each engagement's length in seconds, by identifier
     */
    public function __construct(
        public string $room,
        public int $seconds,
        public array $engagements,
    ) {
    }

    /**
     * The whole minutes the room is taken; a part of a minute left over is not one.
     */
    public function minutes(): int
    {
        return intdiv($this->seconds, 60);
    }
}
