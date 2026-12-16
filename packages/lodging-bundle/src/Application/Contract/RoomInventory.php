<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Application\Contract;

use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;

/**
 * The rooms an event lodges its guests in, and the blocks a hotel holds for it: the application's to keep, from its
 * reservation resources or its configuration. Rooms hold no personal data.
 */
interface RoomInventory
{
    /**
     * @return list<Room> in the order the planner prefers them when a guest named none
     */
    public function rooms(string $event): array;

    /**
     * @return list<RoomBlock>
     */
    public function blocks(string $event): array;
}
