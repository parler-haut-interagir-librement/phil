<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\Service\RoomingList;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomingRow;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomingList::class)]
#[CoversClass(RoomingRow::class)]
#[CoversClass(CoordinatorRow::class)]
final class RoomingListTest extends TestCase
{
    public function testHostsSeeWhoSleepsWhereAndWhenInTheOrderOfTheRoomsAndBeds(): void
    {
        $rows = new RoomingList()->forHosts($this->rooms(), [
            $this->given('zoe', 'gone', 'b1'),
            $this->given('g4', 'cabin-a', 'b1', '2027-06-12', '2027-06-13'),
            $this->given('g3', 'cabin-a', 'b1', '2027-06-11', '2027-06-12'),
            $this->given('g2', 'cabin-b', 'b9'),
            $this->given('g1', 'cabin-b', 'b2'),
            $this->given('g0', 'cabin-b', 'b1'),
        ]);

        self::assertSame(
            [['cabin-b', 'b2', 'g1'], ['cabin-b', 'b1', 'g0'], ['cabin-b', 'b9', 'g2'], ['cabin-a', 'b1', 'g3'], ['cabin-a', 'b1', 'g4'], ['gone', 'b1', 'zoe']],
            array_map(static fn (RoomingRow $row): array => [$row->room, $row->bed, $row->guest], $rows),
        );
        self::assertEquals(new RoomingRow('cabin-b', 'Cabin B', 'b2', 'g1', '2027-06-11', '2027-06-13'), $rows[0]);
        self::assertSame('gone', $rows[5]->roomLabel);
        self::assertSame(['2027-06-12', '2027-06-13'], [$rows[4]->arrival, $rows[4]->departure]);
    }

    public function testTwoGuestsOnTheSameNightsInADoubleBedAreListedByIdentifier(): void
    {
        $rows = new RoomingList()->forHosts($this->rooms(), [$this->given('g2', 'cabin-a', 'b1'), $this->given('g1', 'cabin-a', 'b1')]);

        self::assertSame(['g1', 'g2'], array_map(static fn (RoomingRow $row): string => $row->guest, $rows));
    }

    public function testRoomsUnknownToTheInventoryAreSortedByIdentifier(): void
    {
        $rows = new RoomingList()->forHosts([], [$this->given('g1', 'zz', 'b1'), $this->given('g2', 'aa', 'b2'), $this->given('g3', 'aa', 'b1')]);

        self::assertSame(['g3', 'g2', 'g1'], array_map(static fn (RoomingRow $row): string => $row->guest, $rows));
    }

    public function testTheCoordinatorSeesTheNeedsAndWhetherGuestsWhoAskedEachOtherAreTogether(): void
    {
        $stays = [
            $this->stay('ana', [LodgingNeed::NoUpperBunk], ['ben']),
            $this->stay('ben', [], ['ana']),
            $this->stay('cleo', [LodgingNeed::Quiet], ['dan']),
            $this->stay('dan', [], ['cleo', 'ana']),
            $this->stay('eve', [], ['ana']),
        ];
        $rows = new RoomingList()->forCoordinator($this->rooms(), [
            $this->given('ana', 'cabin-b', 'b1'),
            $this->given('ben', 'cabin-b', 'b2'),
            $this->given('cleo', 'cabin-a', 'b1'),
            $this->given('dan', 'cabin-b', 'b9'),
            $this->given('eve', 'cabin-a', 'b2'),
            $this->given('fay', 'cabin-a', 'b3'),
        ], $stays);

        self::assertSame(
            [
                'ben' => [[], true],
                'ana' => [[LodgingNeed::NoUpperBunk], true],
                'dan' => [[], false],
                'cleo' => [[LodgingNeed::Quiet], false],
                'eve' => [[], null],
                'fay' => [[], null],
            ],
            array_combine(
                array_map(static fn (CoordinatorRow $row): string => $row->row->guest, $rows),
                array_map(static fn (CoordinatorRow $row): array => [$row->needs, $row->together], $rows),
            ),
        );
        self::assertSame('Cabin B', $rows[0]->row->roomLabel);
    }

    public function testGuestsInTheSameRoomOnOtherNightsAreNotTogether(): void
    {
        $stays = [$this->stay('ana', [], ['ben']), $this->stay('ben', [], ['ana'])];
        $rows = new RoomingList()->forCoordinator($this->rooms(), [
            $this->given('ana', 'cabin-a', 'b1', '2027-06-11', '2027-06-12'),
            $this->given('ben', 'cabin-a', 'b2', '2027-06-12', '2027-06-13'),
        ], $stays);

        self::assertFalse($rows[0]->together);
        self::assertFalse($rows[1]->together);
    }

    public function testAPartnerWithoutABedIsNotTogether(): void
    {
        $stays = [$this->stay('ana', [], ['ben']), $this->stay('ben', [], ['ana'])];
        $rows = new RoomingList()->forCoordinator($this->rooms(), [$this->given('ana', 'cabin-a', 'b1')], $stays);

        self::assertFalse($rows[0]->together);
    }

    /**
     * @return list<Room>
     */
    private function rooms(): array
    {
        return [
            new Room('cabin-b', 'Cabin B', [new Bed('b2'), new Bed('b1'), new Bed('b9')]),
            new Room('cabin-a', 'Cabin A', [new Bed('b1'), new Bed('b2'), new Bed('b3')]),
        ];
    }

    private function given(string $guest, string $room, string $bed, string $arrival = '2027-06-11', string $departure = '2027-06-13'): BedAssignment
    {
        return new BedAssignment('gn', $guest, $room, $bed, StayDates::of($arrival, $departure));
    }

    /**
     * @param list<LodgingNeed> $needs
     * @param list<string>      $roommates
     */
    private function stay(string $guest, array $needs, array $roommates): Stay
    {
        return new Stay('gn', $guest, StayDates::of('2027-06-11', '2027-06-13'), $needs, $roommates);
    }
}
