<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Memory;

use Override;
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;

/**
 * Rooms and blocks given by event, for tests and small events; the bundle's default, empty, until the application
 * aliases its own inventory.
 */
final readonly class InMemoryRoomInventory implements RoomInventory
{
    /**
     * @param array<string, list<Room>>      $rooms  by event
     * @param array<string, list<RoomBlock>> $blocks by event
     */
    public function __construct(
        private array $rooms = [],
        private array $blocks = [],
    ) {
    }

    #[Override]
    public function rooms(string $event): array
    {
        return $this->rooms[$event] ?? [];
    }

    #[Override]
    public function blocks(string $event): array
    {
        return $this->blocks[$event] ?? [];
    }
}
