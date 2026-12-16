<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Application;

use Phil\Assignment\Seed;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\BedRefusal;
use Phil\LodgingBundle\Domain\Exception\BedUnavailable;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow;
use Phil\LodgingBundle\Domain\ValueObject\IntakePolicy;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;
use Phil\LodgingBundle\Domain\ValueObject\RoomingRow;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Lodging::class)]
final class LodgingTest extends TestCase
{
    private InMemoryLodgingStore $store;

    private MockClock $clock;

    private Lodging $lodging;

    protected function setUp(): void
    {
        $this->store = new InMemoryLodgingStore();
        $this->clock = new MockClock('2027-04-01 12:00:00 UTC');
        $inventory = new InMemoryRoomInventory(
            ['gn' => [
                new Room('cabin-a', 'Cabin A', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)]),
                new Room('cabin-b', 'Cabin B', [new Bed('double', BedKind::Double)]),
                new Room('hotel-1', 'Hotel 1', [new Bed('b1')]),
            ]],
            ['gn' => [new RoomBlock('hotel', ['hotel-1', 'hotel-2'], '2027-05-01')]],
        );
        $this->lodging = new Lodging($this->store, $inventory, $this->clock, new IntakePolicy([LodgingNeed::NoUpperBunk], 2), 30);
        $this->lodging->open('gn', '2027-06-13');
    }

    public function testOpeningAnEventKeepsItsEndDate(): void
    {
        $event = $this->lodging->open('gn', '2027-06-14');

        self::assertSame('2027-06-14', $event->endDate());
        self::assertSame('2027-06-14', $this->store->event('gn')?->endDate());
    }

    public function testAStayIsTakenInAsThePolicyAllows(): void
    {
        $stay = $this->stay('g1', [LodgingNeed::NoUpperBunk], ['g2'], ['cabin-a']);
        $this->lodging->register($stay);

        self::assertSame($stay, $this->store->stay('gn', 'g1'));
    }

    public function testAStayForAnEventNotOpenIsRefused(): void
    {
        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains('Event "con" is not open to lodging.');

        $this->lodging->register(new Stay('con', 'g1', StayDates::of('2027-06-11', '2027-06-13')));
    }

    public function testANeedThePolicyDoesNotAskIsRefusedAndNothingIsKept(): void
    {
        try {
            $this->lodging->register($this->stay('g1', [LodgingNeed::Quiet]));
            self::fail('The stay was taken in.');
        } catch (InvalidLodging $invalidLodging) {
            self::assertSame('The lodging does not ask for "quiet".', $invalidLodging->getMessage());
        }

        self::assertNull($this->store->stay('gn', 'g1'));
    }

    public function testARoomTheEventDoesNotHaveIsRefused(): void
    {
        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains('The event has no room "cabin-z".');

        $this->lodging->register($this->stay('g1', preferences: ['cabin-a', 'cabin-z']));
    }

    public function testABedIsGivenByHand(): void
    {
        $this->lodging->register($this->stay('g1'));

        $assignment = $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        self::assertEquals(new BedAssignment('gn', 'g1', 'cabin-a', 'up', StayDates::of('2027-06-11', '2027-06-13')), $assignment);
        self::assertEquals($assignment, $this->store->assignment('gn', 'g1'));
    }

    public function testABedRefusedSaysWhyAndChangesNothing(): void
    {
        $this->lodging->register($this->stay('g1', [LodgingNeed::NoUpperBunk]));

        try {
            $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');
            self::fail('The bed was given.');
        } catch (BedUnavailable $bedUnavailable) {
            self::assertSame([BedRefusal::UpperBunk], $bedUnavailable->check->refusals);
        }

        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testADoubleBedGoesToGuestsWhoAskedEachOther(): void
    {
        $this->lodging->register($this->stay('ana', roommates: ['ben']));
        $this->lodging->register($this->stay('ben', roommates: ['ana']));
        $this->lodging->register($this->stay('cleo'));
        $this->lodging->assign('gn', 'ana', 'cabin-b', 'double');
        $this->lodging->assign('gn', 'ben', 'cabin-b', 'double');

        $this->expectException(BedUnavailable::class);

        $this->lodging->assign('gn', 'cleo', 'cabin-b', 'double');
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function wrongBeds(): iterable
    {
        yield 'a guest without a stay' => ['nobody', 'cabin-a', 'low', 'The guest has no stay for the event.'];
        yield 'an unknown room' => ['g1', 'cabin-z', 'low', 'The event has no room "cabin-z".'];
        yield 'an unknown bed' => ['g1', 'cabin-a', 'mid', 'Room "cabin-a" has no bed "mid".'];
    }

    #[DataProvider('wrongBeds')]
    public function testAWrongBedIsRefused(string $guest, string $room, string $bed, string $message): void
    {
        $this->lodging->register($this->stay('g1'));

        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->lodging->assign('gn', $guest, $room, $bed);
    }

    public function testNewNightsGiveTheBedBack(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        $this->lodging->register($this->stay('g1', preferences: ['cabin-b']));
        self::assertNotNull($this->store->assignment('gn', 'g1'), 'The same nights keep the bed.');

        $this->lodging->register(new Stay('gn', 'g1', StayDates::of('2027-06-12', '2027-06-13')));
        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testANeedTheBedNoLongerMeetsGivesItBack(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        $this->lodging->register($this->stay('g1', [LodgingNeed::NoUpperBunk]));

        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testABedInARoomGoneFromTheInventoryIsGivenBack(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->store->saveAssignment(new BedAssignment('gn', 'g1', 'gone', 'b1', StayDates::of('2027-06-11', '2027-06-13')));

        $this->lodging->register($this->stay('g1'));

        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testAnUnknownBedOfAKnownRoomIsGivenBack(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->store->saveAssignment(new BedAssignment('gn', 'g1', 'cabin-a', 'gone', StayDates::of('2027-06-11', '2027-06-13')));

        $this->lodging->register($this->stay('g1'));

        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testWithdrawingRemovesTheStayAndTheBed(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        $this->lodging->withdraw('gn', 'g1');

        self::assertNull($this->store->stay('gn', 'g1'));
        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testUnassigningKeepsTheStay(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        $this->lodging->unassign('gn', 'g1');

        self::assertNotNull($this->store->stay('gn', 'g1'));
        self::assertNull($this->store->assignment('gn', 'g1'));
    }

    public function testAPlanKeepsTheBedsItGives(): void
    {
        $this->lodging->register($this->stay('g1', [LodgingNeed::NoUpperBunk], preferences: ['cabin-a']));
        $this->lodging->register($this->stay('g2', preferences: ['cabin-a']));
        $this->lodging->register($this->stay('g3', preferences: ['hotel-1']));

        $plan = $this->lodging->plan('gn', Seed::fromString('s'));

        self::assertSame('s', $plan->seed);
        self::assertSame(['g1' => 'cabin-a/low', 'g2' => 'cabin-a/up', 'g3' => 'hotel-1/b1'], $this->beds());
    }

    public function testAPlanLeavesOutTheRoomsTheHotelTookBack(): void
    {
        $this->clock->modify('2027-05-01 08:00:00');
        $this->lodging->register($this->stay('g1', preferences: ['hotel-1']));

        self::assertSame(['hotel-1', 'hotel-2'], $this->lodging->releasedRooms('gn'));

        $plan = $this->lodging->plan('gn', Seed::fromString('s'));

        self::assertSame('cabin-a', $plan->assignments[0]->room);
    }

    public function testAPlanForAnEventNotOpenIsRefused(): void
    {
        $this->expectException(InvalidLodging::class);

        $this->lodging->plan('con', Seed::fromString('s'));
    }

    public function testTheHotelTakesBackOnlyTheRoomsNobodySleepsIn(): void
    {
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'hotel-1', 'b1');

        self::assertSame([], $this->lodging->releasedRooms('gn'));

        $this->clock->modify('2027-05-01 00:00:00');

        self::assertSame(['hotel-2'], $this->lodging->releasedRooms('gn'));
        self::assertSame([], $this->lodging->releasedRooms('con'));
    }

    public function testRoomsInTwoBlocksAreTakenBackOnce(): void
    {
        $lodging = new Lodging($this->store, new InMemoryRoomInventory([], ['gn' => [
            new RoomBlock('one', ['r1', 'r2'], '2027-03-01'),
            new RoomBlock('two', ['r2', 'r3'], '2027-03-01'),
        ]]), $this->clock);

        self::assertSame(['r1', 'r2', 'r3'], $lodging->releasedRooms('gn'));
    }

    public function testTheTwoViews(): void
    {
        $this->lodging->register($this->stay('ana', [LodgingNeed::NoUpperBunk], ['ben']));
        $this->lodging->register($this->stay('ben', roommates: ['ana']));
        $this->lodging->assign('gn', 'ana', 'cabin-a', 'low');
        $this->lodging->assign('gn', 'ben', 'cabin-a', 'up');

        self::assertEquals([
            new RoomingRow('cabin-a', 'Cabin A', 'low', 'ana', '2027-06-11', '2027-06-13'),
            new RoomingRow('cabin-a', 'Cabin A', 'up', 'ben', '2027-06-11', '2027-06-13'),
        ], $this->lodging->roomingList('gn'));
        self::assertEquals([
            new CoordinatorRow(new RoomingRow('cabin-a', 'Cabin A', 'low', 'ana', '2027-06-11', '2027-06-13'), [LodgingNeed::NoUpperBunk], true),
            new CoordinatorRow(new RoomingRow('cabin-a', 'Cabin A', 'up', 'ben', '2027-06-11', '2027-06-13'), [], true),
        ], $this->lodging->coordinatorList('gn'));
    }

    public function testThePurgeRemovesEverythingOfTheEventsEndedLongEnoughAgo(): void
    {
        $this->lodging->open('early', '2027-05-01');
        $this->lodging->register($this->stay('g1'));
        $this->lodging->assign('gn', 'g1', 'cabin-a', 'up');

        self::assertSame([], $this->lodging->purgeEnded());

        $this->clock->modify('2027-06-01 00:00:00');
        self::assertSame(['early'], $this->lodging->purgeEnded());
        self::assertNotNull($this->store->event('gn'));

        $this->clock->modify('2027-07-12 23:59:59');
        self::assertSame([], $this->lodging->purgeEnded());

        $this->clock->modify('2027-07-13 00:00:00');
        self::assertSame(['gn'], $this->lodging->purgeEnded());
        self::assertNull($this->store->event('gn'));
        self::assertSame([], $this->store->stays('gn'));
        self::assertSame([], $this->store->assignments('gn'));
        self::assertSame([], $this->lodging->purgeEnded());
    }

    public function testTheDefaultPurgeComesThirtyDaysAfter(): void
    {
        $lodging = new Lodging($this->store, new InMemoryRoomInventory(), $this->clock);
        $lodging->open('early', '2027-03-03');

        self::assertSame([], $lodging->purgeEnded());

        $this->clock->modify('2027-04-02 00:00:00');
        self::assertSame(['early'], $lodging->purgeEnded());
    }

    public function testThePurgeMayComeTheDayAfter(): void
    {
        $lodging = new Lodging($this->store, new InMemoryRoomInventory(), $this->clock, purgeAfterDays: 0);
        $lodging->open('today', '2027-04-01');
        $lodging->open('yesterday', '2027-03-31');

        self::assertSame(['today', 'yesterday'], $lodging->purgeEnded());
    }

    public function testThePurgeComesZeroDaysOrMoreAfter(): void
    {
        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains('The purge comes 0 or more days after an event ends.');

        new Lodging($this->store, new InMemoryRoomInventory(), $this->clock, purgeAfterDays: -1);
    }

    /**
     * @return array<string, string>
     */
    private function beds(): array
    {
        $beds = [];

        foreach ($this->store->assignments('gn') as $assignment) {
            $beds[$assignment->guest] = $assignment->room.'/'.$assignment->bed;
        }

        return $beds;
    }

    /**
     * @param list<LodgingNeed> $needs
     * @param list<string>      $roommates
     * @param list<string>      $preferences
     */
    private function stay(string $guest, array $needs = [], array $roommates = [], array $preferences = []): Stay
    {
        return new Stay('gn', $guest, StayDates::of('2027-06-11', '2027-06-13'), $needs, $roommates, $preferences);
    }
}
