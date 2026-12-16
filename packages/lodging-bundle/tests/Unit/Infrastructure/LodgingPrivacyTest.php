<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Infrastructure;

use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Privacy\LodgingPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LodgingPrivacy::class)]
final class LodgingPrivacyTest extends TestCase
{
    public function testTheExportGivesTheGuestsStaysAndBedsButNotWhoAskedForThem(): void
    {
        $store = new InMemoryLodgingStore();
        $store->saveStay(new Stay('gn', 'g1', StayDates::of('2027-06-11', '2027-06-13'), [LodgingNeed::NoUpperBunk], ['g2'], ['r1']));
        $store->saveStay(new Stay('con', 'g1', StayDates::of('2027-08-01', '2027-08-02')));
        $store->saveStay(new Stay('gn', 'g2', StayDates::of('2027-06-11', '2027-06-13'), roommates: ['g1']));
        $store->saveAssignment(new BedAssignment('gn', 'g1', 'r1', 'b2', StayDates::of('2027-06-11', '2027-06-13')));

        $privacy = new LodgingPrivacy($store, ['t_stay', 't_bed']);

        self::assertSame('lodging', $privacy->module()->value);
        self::assertSame(['stays' => [
            [
                'event' => 'con',
                'arrival' => '2027-08-01',
                'departure' => '2027-08-02',
                'needs' => [],
                'roommates_asked' => [],
                'preferred_rooms' => [],
                'bed' => null,
            ],
            [
                'event' => 'gn',
                'arrival' => '2027-06-11',
                'departure' => '2027-06-13',
                'needs' => ['no_upper_bunk'],
                'roommates_asked' => ['g2'],
                'preferred_rooms' => ['r1'],
                'bed' => ['room' => 'r1', 'bed' => 'b2'],
            ],
        ]], $privacy->export(DataSubject::fromString('g1')));
        self::assertSame([], $privacy->export(DataSubject::fromString('g9')));
    }

    public function testTheErasureRemovesEverythingOfTheGuestAndReportsTheSameTwice(): void
    {
        $store = new InMemoryLodgingStore();
        $store->saveStay(new Stay('gn', 'g1', StayDates::of('2027-06-11', '2027-06-13')));
        $store->saveStay(new Stay('gn', 'g2', StayDates::of('2027-06-11', '2027-06-13')));
        $store->saveAssignment(new BedAssignment('gn', 'g1', 'r1', 'b2', StayDates::of('2027-06-11', '2027-06-13')));

        $privacy = new LodgingPrivacy($store, ['t_stay', 't_bed']);

        $first = $privacy->erase(DataSubject::fromString('g1'));
        $second = $privacy->erase(DataSubject::fromString('g1'));

        self::assertSame('lodging', $first->module->value);
        self::assertSame(['t_stay' => ErasureEffect::Deleted, 't_bed' => ErasureEffect::Deleted], $first->effects);
        self::assertEquals($first, $second);
        self::assertSame([], $store->staysOf('g1'));
        self::assertSame([], $store->assignmentsOf('g1'));
        self::assertCount(1, $store->staysOf('g2'));
    }
}
