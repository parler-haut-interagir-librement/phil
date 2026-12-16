<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Contract;

use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of the contract, run on each.
 */
abstract class LodgingStoreTestCase extends TestCase
{
    abstract protected function store(): LodgingStore;

    public function testAnEventIsOpenedThenMoved(): void
    {
        $store = $this->store();
        self::assertNull($store->event('gn'));

        $store->saveEvent(new LodgingEvent('gn', '2027-06-13'));
        $store->saveEvent(new LodgingEvent('con', '2027-08-01'));
        $store->saveEvent(new LodgingEvent('gn', '2027-06-14'));

        self::assertSame('2027-06-14', $store->event('gn')?->endDate());
        self::assertSame(['con', 'gn'], array_map(static fn (LodgingEvent $event): string => $event->id, $store->events()));
    }

    public function testAStayComesBackWhole(): void
    {
        $store = $this->store();
        $stay = new Stay('gn', 'g1', StayDates::of('2027-06-11', '2027-06-13'), [LodgingNeed::Quiet, LodgingNeed::NoUpperBunk], ['g3', 'g2'], ['r2', 'r1']);
        $store->saveStay($stay);

        self::assertEquals($stay, $store->stay('gn', 'g1'));
        self::assertNull($store->stay('gn', 'g2'));
        self::assertNull($store->stay('con', 'g1'));

        $bare = new Stay('gn', 'g1', StayDates::of('2027-06-12', '2027-06-13'));
        $store->saveStay($bare);

        self::assertEquals($bare, $store->stay('gn', 'g1'));
    }

    public function testStaysComeInGuestOrderForTheirEvent(): void
    {
        $store = $this->store();
        $store->saveStay($this->stay('gn', 'g2'));
        $store->saveStay($this->stay('gn', 'g1'));
        $store->saveStay($this->stay('con', 'g0'));

        self::assertSame(['g1', 'g2'], array_map(static fn (Stay $stay): string => $stay->guest, $store->stays('gn')));
        self::assertSame([], $store->stays('other'));
    }

    public function testABedComesBackWholeAndIsReplaced(): void
    {
        $store = $this->store();
        $bed = new BedAssignment('gn', 'g1', 'r1', 'b1', StayDates::of('2027-06-11', '2027-06-13'));
        $store->saveAssignment($bed);
        $store->saveAssignment(new BedAssignment('gn', 'g0', 'r2', 'b1', StayDates::of('2027-06-11', '2027-06-12')));

        self::assertEquals($bed, $store->assignment('gn', 'g1'));
        self::assertSame(['g0', 'g1'], array_map(static fn (BedAssignment $assignment): string => $assignment->guest, $store->assignments('gn')));

        $moved = new BedAssignment('gn', 'g1', 'r3', 'b2', StayDates::of('2027-06-12', '2027-06-14'));
        $store->saveAssignment($moved);

        self::assertEquals($moved, $store->assignment('gn', 'g1'));
        self::assertCount(2, $store->assignments('gn'));
        self::assertNull($store->assignment('con', 'g1'));
        self::assertSame([], $store->assignments('con'));
    }

    public function testRemovingABedKeepsTheStay(): void
    {
        $store = $this->store();
        $store->saveStay($this->stay('gn', 'g1'));
        $store->saveAssignment($this->bed('gn', 'g1'));
        $store->saveAssignment($this->bed('gn', 'g2'));
        $store->saveAssignment($this->bed('con', 'g1'));

        $store->removeAssignment('gn', 'g1');

        self::assertNull($store->assignment('gn', 'g1'));
        self::assertNotNull($store->assignment('con', 'g1'));
        self::assertNotNull($store->assignment('gn', 'g2'));
        self::assertNotNull($store->stay('gn', 'g1'));
    }

    public function testRemovingAStayRemovesItsBedOnly(): void
    {
        $store = $this->store();
        $store->saveStay($this->stay('gn', 'g1'));
        $store->saveAssignment($this->bed('gn', 'g1'));
        $store->saveStay($this->stay('gn', 'g2'));
        $store->saveAssignment($this->bed('gn', 'g2'));
        $store->saveStay($this->stay('con', 'g1'));
        $store->saveAssignment($this->bed('con', 'g1'));

        $store->removeStay('gn', 'g1');

        self::assertNull($store->stay('gn', 'g1'));
        self::assertNull($store->assignment('gn', 'g1'));
        self::assertNotNull($store->stay('gn', 'g2'));
        self::assertNotNull($store->assignment('gn', 'g2'));
        self::assertNotNull($store->stay('con', 'g1'));
        self::assertNotNull($store->assignment('con', 'g1'));
    }

    public function testAGuestsDataAcrossEventsIsFoundAndForgotten(): void
    {
        $store = $this->store();

        foreach (['gn', 'con'] as $event) {
            foreach (['g1', 'g2'] as $guest) {
                $store->saveStay($this->stay($event, $guest));
                $store->saveAssignment($this->bed($event, $guest));
            }
        }

        self::assertSame(['con', 'gn'], array_map(static fn (Stay $stay): string => $stay->event, $store->staysOf('g1')));
        self::assertSame(['con', 'gn'], array_map(static fn (BedAssignment $assignment): string => $assignment->event, $store->assignmentsOf('g1')));

        $store->forget('g1');
        $store->forget('g1');

        self::assertSame([], $store->staysOf('g1'));
        self::assertSame([], $store->assignmentsOf('g1'));
        self::assertCount(2, $store->staysOf('g2'));
        self::assertCount(2, $store->assignmentsOf('g2'));
    }

    public function testPurgingAnEventRemovesItWithItsStaysAndBeds(): void
    {
        $store = $this->store();

        foreach (['gn', 'con'] as $event) {
            $store->saveEvent(new LodgingEvent($event, '2027-06-13'));
            $store->saveStay($this->stay($event, 'g1'));
            $store->saveAssignment($this->bed($event, 'g1'));
        }

        $store->purge('gn');

        self::assertNull($store->event('gn'));
        self::assertSame([], $store->stays('gn'));
        self::assertSame([], $store->assignments('gn'));
        self::assertNotNull($store->event('con'));
        self::assertCount(1, $store->stays('con'));
        self::assertCount(1, $store->assignments('con'));
    }

    protected function stay(string $event, string $guest): Stay
    {
        return new Stay($event, $guest, StayDates::of('2027-06-11', '2027-06-13'));
    }

    protected function bed(string $event, string $guest): BedAssignment
    {
        return new BedAssignment($event, $guest, 'r1', 'b-'.$guest, StayDates::of('2027-06-11', '2027-06-13'));
    }
}
