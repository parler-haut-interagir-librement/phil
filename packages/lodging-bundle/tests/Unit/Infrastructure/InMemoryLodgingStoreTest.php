<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Phil\LodgingBundle\Tests\Contract\LodgingStoreTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryLodgingStore::class)]
#[CoversClass(InMemoryRoomInventory::class)]
final class InMemoryLodgingStoreTest extends LodgingStoreTestCase
{
    public function testTheInventoryGivesTheRoomsAndBlocksOfAnEvent(): void
    {
        $room = new Room('r1', 'Room 1', [new Bed('b1')]);
        $block = new RoomBlock('k1', ['r1'], '2027-05-01');
        $inventory = new InMemoryRoomInventory(['gn' => [$room]], ['gn' => [$block]]);

        self::assertSame([$room], $inventory->rooms('gn'));
        self::assertSame([$block], $inventory->blocks('gn'));
        self::assertSame([], $inventory->rooms('con'));
        self::assertSame([], $inventory->blocks('con'));
        self::assertSame([], new InMemoryRoomInventory()->rooms('gn'));
    }

    #[Override]
    protected function store(): LodgingStore
    {
        return new InMemoryLodgingStore();
    }
}
