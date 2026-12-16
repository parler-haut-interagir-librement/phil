<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

/**
 * A line of the rooming list hosts and the hotel see: who sleeps where and when, nothing else.
 */
final readonly class RoomingRow
{
    public function __construct(
        public string $room,
        public string $roomLabel,
        public string $bed,
        public string $guest,
        public string $arrival,
        public string $departure,
    ) {
    }
}
