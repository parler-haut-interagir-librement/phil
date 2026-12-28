<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Event\ExpiryBlocked;
use Phil\ContentExpiry\Event\PublicationMissed;
use Phil\ContentExpiry\MissedDates;
use Phil\ContentExpiry\MissedDatesReport;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MissedDates::class)]
#[CoversClass(MissedDatesReport::class)]
final class MissedDatesTest extends TestCase
{
    /**
     * The action was refused three times and the schedule gave up: it is tried again each day, and the team told.
     */
    public function testAnExpiryGivenUpIsPlannedAgainWithAWarning(): void
    {
        $world = new World();
        $page = $world->online();
        $record = new ExpiryRecord($page, reviewer: 'bob', expiresAt: World::at('2027-03-01 06:00:00'), action: 'move', target: 'archives', blockedReason: 'A draft is in progress.');
        $world->store->save($record);

        self::assertEquals(new MissedDatesReport(1, 0, 0, 0), $world->missedDates->run());
        self::assertSame(['page:1@en expire' => '2027-03-01 12:00:00 UTC'], $world->plans->planned);
        self::assertEquals([new ExpiryBlocked($page, 'bob', 'move', 'archives', World::at('2027-03-01 06:00:00'), 'A draft is in progress.')], $world->announced->flush());

        // Still planned: the schedule is only late.
        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertSame([], $world->announced->events);
    }

    public function testWhatIsNotMissedIsLeftAlone(): void
    {
        $world = new World();
        $at = World::at('2027-03-01');
        $world->store->save(new ExpiryRecord($world->online(id: 'later'), expiresAt: World::at('2027-03-01 12:00:01'), action: 'move'));
        $world->store->save(new ExpiryRecord($world->online(id: 'done'), expiresAt: $at, action: 'move', expiredAt: $at));
        $world->store->save(new ExpiryRecord($world->draft(id: 'ended'), visibleFrom: World::at('2027-02-01'), expiresAt: World::at('2027-03-01 12:00:00'), action: 'mark', expiredAt: $at));
        $world->store->save(new ExpiryRecord($world->online(id: 'online'), visibleFrom: World::at('2027-04-01')));
        $world->site->put(World::page(id: 'edited'), new ContentFacts(1, $at, true));
        $world->store->save(new ExpiryRecord(World::page(id: 'edited'), visibleFrom: World::at('2027-04-01')));
        $world->site->put(World::page(id: 'unwritten'), new ContentFacts(null, null));
        $world->store->save(new ExpiryRecord(World::page(id: 'unwritten'), visibleFrom: World::at('2027-04-01')));
        $world->store->save(new ExpiryRecord(World::page(id: 'gone'), visibleFrom: World::at('2027-04-01')));

        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertSame([], $world->plans->planned);
        self::assertEquals(World::at('2027-04-01'), $world->record(World::page(id: 'online'))?->visibleFrom);
    }

    /**
     * A publication brought forward by hand is refused, and never tried again: the content would stay offline.
     */
    public function testTheEndOfAnEmbargoIsPlannedAgain(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->draft(), visibleFrom: World::at('2027-03-01 12:00:01')));

        self::assertEquals(new MissedDatesReport(0, 1, 0, 0), $world->missedDates->run());
        self::assertSame(['page:1@en publish' => '2027-03-01 12:00:01 UTC'], $world->plans->planned);
        self::assertSame([], $world->announced->events);
        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
    }

    public function testAScheduleThatRefusesIsLeftToItsBatch(): void
    {
        $world = new World();
        $world->plans->refuses = true;
        $world->store->save(new ExpiryRecord($world->online(), expiresAt: World::at('2027-03-01'), action: 'move'));

        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertSame([], $world->announced->events);
    }

    public function testEveryRecordIsLookedAt(): void
    {
        $world = new World();
        $world->announced->fails = true;

        for ($id = 0; $id < 101; ++$id) {
            $world->store->save(new ExpiryRecord($world->online(id: (string) $id), expiresAt: World::at('2027-03-01'), action: 'move'));
            $world->store->save(new ExpiryRecord($world->draft('fr', (string) $id), visibleFrom: World::at('2027-04-01')));
        }

        self::assertEquals(new MissedDatesReport(101, 101, 0, 101), $world->missedDates->run());
        self::assertCount(202, $world->plans->planned);
    }

    /**
     * Refused once too early, the publication missed its date: it comes at the next run of the schedule, and the team knows.
     */
    #[TestWith([null])]
    #[TestWith(['2027-03-01 12:00:01'])]
    public function testAnEmbargoThatEndedMeanwhileIsPublishedLateWithAWarning(?string $expiresAt): void
    {
        $world = new World();
        $page = $world->draft();
        $world->store->save(new ExpiryRecord($page, reviewer: 'bob', visibleFrom: World::at('2027-03-01 12:00:00'), expiresAt: null === $expiresAt ? null : World::at($expiresAt), action: 'mark'));

        self::assertEquals(new MissedDatesReport(0, 0, 1, 0), $world->missedDates->run());
        self::assertSame(['page:1@en publish' => '2027-03-01 12:00:00 UTC'], $world->plans->planned);
        self::assertEquals([new PublicationMissed($page, 'bob', World::at('2027-03-01 12:00:00'))], $world->announced->flush());
        self::assertEquals(World::at('2027-03-01 12:00:00'), $world->record()?->visibleFrom);
        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertSame([], $world->announced->events);
    }

    public function testALatePublicationIsPlannedNow(): void
    {
        $world = new World();
        $world->announced->fails = true;
        $world->store->save(new ExpiryRecord($world->draft(), visibleFrom: World::at('2027-02-01')));
        $world->store->save(new ExpiryRecord($world->draft('fr'), visibleFrom: World::at('2027-02-02')));

        self::assertEquals(new MissedDatesReport(0, 0, 2, 2), $world->missedDates->run());
        self::assertSame(['page:1@en publish' => '2027-03-01 12:00:00 UTC', 'page:1@fr publish' => '2027-03-01 12:00:00 UTC'], $world->plans->planned);
    }

    /**
     * Published at its date, then taken offline by hand: it must stay offline.
     */
    public function testAnEmbargoThatWasHonouredIsOver(): void
    {
        $world = new World();
        $page = $world->online();
        $world->store->save(new ExpiryRecord($page, visibleFrom: World::at('2027-03-01 12:00:00')));

        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertNull($world->record()?->visibleFrom);

        $world->draft();

        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertSame([], $world->plans->planned);
    }

    public function testDatesMovedMeanwhileAreLeftAlone(): void
    {
        $world = new World();
        $page = $world->online();
        $record = $world->store->save(new ExpiryRecord($page, visibleFrom: World::at('2027-02-01')));
        $world->site->meanwhile = static fn (): ExpiryRecord => $world->store->save($record->embargoedUntil(World::at('2027-04-01')));

        self::assertEquals(new MissedDatesReport(0, 0, 0, 0), $world->missedDates->run());
        self::assertEquals(World::at('2027-04-01'), $world->record()?->visibleFrom);
    }
}
