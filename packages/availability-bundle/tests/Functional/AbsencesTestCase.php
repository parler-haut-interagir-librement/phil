<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Phil\Availability\AbsenceReason;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\AvailabilityPurge;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Application\Exception\AbsenceNotFound;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Event\AbsenceChanged;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRecorded;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRemoved;
use Phil\AvailabilityBundle\Domain\Event\HolidayFeedFailed;
use Phil\AvailabilityBundle\Domain\Event\ReservationsOverlapped;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineFeedStates;
use Phil\AvailabilityBundle\Tests\Functional\App\NoFeed;
use Phil\Reservation\Interval;
use Phil\Reservation\ViolationCode;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * The services of the bundle over the reservations of the application, on the database of an environment.
 */
abstract class AbsencesTestCase extends AvailabilityTestCase
{
    public function testAMigrationOfTheOrmLeavesNothingToDo(): void
    {
        self::assertSame([], new SchemaValidator($this->service(EntityManagerInterface::class))->getUpdateSchemaList());
    }

    public function testAnAbsenceRefusesNewReservationsAndNamesThoseAlreadyMade(): void
    {
        $made = $this->reservations()->book($this->ana->id, $this->at('2027-03-10 10:00'), $this->at('2027-03-10 11:00'));
        $held = $this->reservations()->hold($this->ana->id, $this->at('2027-03-11 10:00'), $this->at('2027-03-11 11:00'));
        $before = $this->reservations()->book($this->ana->id, $this->at('2027-03-07 23:00'), $this->at('2027-03-08 00:00'));
        $recorded = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12')));

        // The one that ends as the absence starts is not touched; a hold is.
        self::assertSame([$made->id, $held->id], $recorded->alert?->bookingIds());
        self::assertNotContains($before->id, $recorded->alert->bookingIds());
        self::assertEquals(new ReservationsOverlapped($recorded->id->toString(), $this->ana->id, [$made->id, $held->id]), $this->events()->ours[1]);

        $this->forget();
        self::assertTrue($this->reservations()->check($this->ana->id, $this->at('2027-03-09 10:00'), $this->at('2027-03-09 11:00'))->has(ViolationCode::Unavailable));
        self::assertTrue($this->reservations()->check($this->ana->id, $this->at('2027-03-13 00:00'), $this->at('2027-03-13 01:00'))->allowed());
        self::assertSame([], $this->reservations()->slots($this->ana->id, $this->at('2027-03-09 00:00'), $this->at('2027-03-10 00:00'), 60));
        // A hold still valid was accepted: it can be confirmed.
        $this->reservations()->confirm($held->id);

        $this->expectException(ReservationRefused::class);
        $this->reservations()->book($this->ana->id, $this->at('2027-03-09 10:00'), $this->at('2027-03-09 11:00'));
    }

    public function testAChangeTellsTheNewReservationsOnlyAndRefusesAnOldVersion(): void
    {
        $first = $this->reservations()->book($this->ana->id, $this->at('2027-03-10 10:00'), $this->at('2027-03-10 11:00'));
        $second = $this->reservations()->book($this->ana->id, $this->at('2027-03-20 10:00'), $this->at('2027-03-20 11:00'));
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12')))->id;
        $longer = new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-25'));

        self::assertSame([$second->id], $this->absences()->change($id, $longer, 1)->alert?->bookingIds());
        self::assertSame([$first->id, $second->id], $this->absences()->overlapping($id)?->bookingIds());

        $this->expectException(AbsenceConflict::class);
        $this->absences()->change($id, $longer, 1);
    }

    public function testEachChangeIsToldOnceAndNothingIsToldOfWhatFails(): void
    {
        $draft = new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'));
        $id = $this->absences()->record($draft)->id;
        $this->absences()->change($id, new AbsenceDraft($this->bob->id, $draft->interval), 1);
        $this->absences()->remove($id);
        $told = [new AbsenceRecorded($id->toString(), $this->ana->id), new AbsenceChanged($id->toString(), $this->bob->id), new AbsenceRemoved($id->toString(), $this->bob->id)];
        self::assertEquals($told, $this->events()->ours);
        self::assertNull($this->service(AbsenceRepository::class)->get($id));

        foreach ([
            AbsenceNotFound::class => fn (): mixed => $this->absences()->change($id, $draft, 1),
            AbsenceNotFound::class.' ' => function () use ($id): void { $this->absences()->remove($id); },
            AbsenceNotFound::class.'  ' => fn (): mixed => $this->absences()->overlapping($id),
            NotFound::class => fn (): mixed => $this->absences()->record(new AbsenceDraft('unknown', $draft->interval)),
            NotFound::class.' ' => fn (): mixed => $this->absences()->record(new AbsenceDraft($this->ana->id, $draft->interval, forwardTo: 'unknown')),
        ] as $exception => $call) {
            try {
                $call();
                self::fail($exception);
            } catch (AbsenceNotFound|NotFound $notFound) {
                self::assertSame(trim($exception), $notFound::class);
            }
        }

        self::assertEquals($told, $this->events()->ours);
    }

    public function testTheReplacementIsNamedWhenItCanTakeTheRequest(): void
    {
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), AbsenceReason::Sickness, false, 'Back on the 15th.', 'Surgery on the 9th.', $this->bob->id));
        $asked = new Interval($this->at('2027-03-09 10:00'), $this->at('2027-03-09 11:00'));
        $notices = $this->service(AwayNotices::class);

        $notice = $notices->for($this->ana->id, $asked);
        self::assertSame([$this->bob->id, 'Bob'], [$notice?->takenBy, $notice?->takenByName]);
        self::assertSame('Back on the 15th.', $notice?->absences[0]->note);
        self::assertNull($notice->absences[0]->reason);
        self::assertStringNotContainsString('Surgery', serialize($notice));
        self::assertStringNotContainsString('Surgery', serialize($this->events()->ours));

        $this->reservations()->book($this->bob->id, $asked->start, $asked->end);
        self::assertNull($notices->for($this->ana->id, $asked)?->takenBy);
        self::assertNull($notices->for($this->ana->id, new Interval($this->at('2027-03-13 10:00'), $this->at('2027-03-13 11:00'))));
    }

    public function testAForwardThatComesBackLeadsNowhereAndIsStillRecorded(): void
    {
        $days = $this->days('2027-03-08', '2027-03-12');
        self::assertFalse($this->absences()->record(new AbsenceDraft($this->ana->id, $days, forwardTo: $this->bob->id))->leadsNowhere());
        self::assertTrue($this->absences()->record(new AbsenceDraft($this->bob->id, $days, forwardTo: $this->ana->id))->leadsNowhere());

        $this->bob->activate(false);
        $this->service(ResourceRepository::class)->save($this->bob);
        $this->expectException(NotFound::class);
        $this->absences()->record(new AbsenceDraft($this->ana->id, $days, forwardTo: $this->bob->id));
    }

    public function testASpecialDateOpensAHolidayAndClosesAnOrdinaryDay(): void
    {
        self::assertSame(0, $this->service(HolidayFeeds::class)->refreshDue());
        $holiday = [$this->at('2027-06-24 10:00'), $this->at('2027-06-24 11:00')];
        self::assertTrue($this->reservations()->check($this->ana->id, ...$holiday)->has(ViolationCode::Unavailable));
        self::assertSame(['Fête nationale'], $this->service(AwayNotices::class)->for($this->ana->id, new Interval(...$holiday))?->holidays);

        $dates = $this->service(SpecialDates::class);
        $dates->set($this->ana->id, '2027-06-23', '2027-06-25', []);
        $dates->set($this->ana->id, '2027-06-24', '2027-06-24', [[540, 720]]);
        self::assertTrue($this->reservations()->check($this->ana->id, ...$holiday)->allowed());
        self::assertNull($this->service(AwayNotices::class)->for($this->ana->id, new Interval(...$holiday)));
        self::assertTrue($this->reservations()->check($this->ana->id, $this->at('2027-06-23 10:00'), $this->at('2027-06-23 11:00'))->has(ViolationCode::Unavailable));
        self::assertCount(3, $this->service(DateRepository::class)->between($this->ana->id, '2027-06-01', '2027-06-30'));

        self::assertTrue($dates->remove($this->ana->id, '2027-06-24'));
        self::assertFalse($dates->remove($this->ana->id, '2027-06-24'));
        self::assertTrue($this->reservations()->check($this->ana->id, ...$holiday)->has(ViolationCode::Unavailable));

        $this->expectException(InvalidStoredValue::class);
        $dates->set($this->ana->id, '2027-01-01', '2028-01-02', []);
    }

    /**
     * The times offered are those accepted, over days that hold all there is: the holiday, a special date, one that
     * passes midnight, and an absence of a few hours.
     */
    public function testEveryTimeOfferedIsAccepted(): void
    {
        $this->service(HolidayFeeds::class)->refreshDue();
        $this->ana->openOn([1 => [[540, 1020]], 2 => [[540, 1020]], 3 => [[540, 1020]], 4 => [[540, 1020]], 5 => [[540, 1020]]]);
        $this->service(ResourceRepository::class)->save($this->ana);
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-06-26', '2027-06-26', [[1200, 1560]]);
        $this->absences()->record(new AbsenceDraft($this->ana->id, new Interval($this->at('2027-06-23 11:30'), $this->at('2027-06-23 14:00'))));
        $offered = array_map(static fn (Interval $slot): int => $slot->from, $this->reservations()->slots($this->ana->id, $this->at('2027-06-22'), $this->at('2027-06-28'), 60));
        $accepted = [];

        for ($start = $this->at('2027-06-22'); $start < $this->at('2027-06-28'); $start = $start->modify('+1 hour')) {
            if ($this->reservations()->check($this->ana->id, $start, $start->modify('+1 hour'))->allowed()) {
                $accepted[] = $start->getTimestamp();
            }
        }

        // Eight hours on Tuesday, five on Wednesday, none on Thursday, eight on Friday, and six in the night of Saturday.
        self::assertCount(8 + 5 + 8 + 6, $accepted);
        self::assertSame([], array_diff($accepted, $offered));

        foreach ($offered as $slot) {
            $start = new DateTimeImmutable('@'.$slot);
            self::assertTrue($this->reservations()->check($this->ana->id, $start, $start->modify('+1 hour'))->allowed(), $start->format(\DATE_ATOM));
        }
    }

    public function testAYearOfDatesIsSetAtOnceAndNotADayMore(): void
    {
        $dates = $this->service(SpecialDates::class);
        $dates->set($this->ana->id, '2028-01-01', '2028-12-31', []);

        $kept = $this->service(DateRepository::class)->between($this->ana->id, '2028-01-01', '2028-12-31');
        self::assertCount(366, $kept);
        self::assertSame('2028-01-02', $kept[1]->day());

        foreach ([InvalidStoredValue::class => [$this->ana->id, '2029-01-01', '2030-01-02'], NotFound::class => ['unknown', '2029-01-01', '2029-01-01']] as $exception => $days) {
            try {
                $dates->set(...[...$days, []]);
                self::fail($exception);
            } catch (InvalidStoredValue|NotFound $refused) {
                self::assertSame($exception, $refused::class);
            }
        }
    }

    public function testAYearTypedByMistakeIsClosed(): void
    {
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12')));

        foreach (['0999-06-01', '9998-06-01', '9999-12-30'] as $day) {
            self::assertTrue($this->reservations()->check($this->ana->id, $this->at($day.' 10:00'), $this->at($day.' 11:00'))->has(ViolationCode::Unavailable), $day);
        }
    }

    public function testAHolidayWorkedAndAFeedNotFollowed(): void
    {
        $this->service(HolidayFeeds::class)->refreshDue();
        $profiles = $this->service(ProfileRepository::class);
        $holiday = [$this->at('2027-06-24 10:00'), $this->at('2027-06-24 11:00')];

        foreach ([[['quebec'], ['Fête nationale']], [['quebec'], ['national']], [[], []], [['removed'], []]] as [$calendars, $worked]) {
            $profile = $profiles->get($this->ana->id);
            self::assertNotNull($profile);
            $profile->follow($calendars, $worked);
            $profiles->save($profile);
            self::assertTrue($this->reservations()->check($this->ana->id, ...$holiday)->allowed());
        }
    }

    public function testAFeedThatFailsKeepsItsHolidaysAndADamagedOneStartsAgain(): void
    {
        $feeds = $this->service(HolidayFeeds::class);
        $source = $this->service(NoFeed::class);
        $states = $this->service(FeedStates::class);
        self::assertTrue($feeds->overview()[0]->isEmpty());

        self::assertSame(0, $feeds->refreshDue());
        self::assertSame(0, $feeds->refreshDue());
        self::assertSame(1, $source->reads);
        self::assertFalse($feeds->refresh('quebec'));
        self::assertNull($feeds->refresh('unknown'));

        $source->fails = true;
        $this->clock()->sleep(301);
        self::assertTrue($feeds->refresh('quebec'));
        self::assertEquals([new HolidayFeedFailed('quebec', 1)], $this->events()->ours);
        self::assertSame(['unreachable', 1], [$feeds->overview()[0]->problem, \count($feeds->overview()[0]->next)]);
        self::assertStringNotContainsString('private-secret', serialize($feeds->overview()).serialize($states->load('quebec')));
        // After a failure, no need to wait.
        self::assertTrue($feeds->refresh('quebec'));

        $this->service(EntityManagerInterface::class)->getConnection()->update('phil_availability_feed', ['state' => '{"feed":'], ['feed' => 'quebec']);
        self::assertTrue($states->isDamaged('quebec'));
        self::assertNull($states->load('quebec'));
        self::assertTrue($feeds->overview()[0]->damaged);

        $source->fails = false;
        self::assertSame(0, $feeds->refreshDue());
        self::assertFalse($states->isDamaged('quebec'));
        self::assertCount(1, $this->service(FeedStates::class)->load('quebec')->holidays ?? []);
    }

    public function testADamagedStateIsLoggedWithTheNameOfItsFeed(): void
    {
        $this->service(HolidayFeeds::class)->refreshDue();
        $manager = $this->service(EntityManagerInterface::class);
        $logger = new BufferingLogger();
        $states = new DoctrineFeedStates($manager, $logger);
        self::assertNotNull($states->load('quebec'));
        self::assertNull($states->load('unknown'));
        self::assertSame([], $logger->cleanLogs());

        foreach (['{"feed":', '[]', 'null', '{"feed":"france","holidays":[],"failures":0}'] as $state) {
            $manager->getConnection()->update('phil_availability_feed', ['state' => $state], ['feed' => 'quebec']);
            $logger = new BufferingLogger();
            self::assertNull(new DoctrineFeedStates($manager, $logger)->load('quebec'), $state);
            self::assertNull(new DoctrineFeedStates($manager)->load('quebec'), $state);
            self::assertSame([['feed' => 'quebec']], array_column($logger->cleanLogs(), 2), $state);
        }
    }

    public function testEachFeedKeepsItsOwnState(): void
    {
        $states = $this->service(FeedStates::class);
        $read = static fn (string $id, string $day): FeedState => FeedState::of(new HolidayFeed($id, 'https://calendar.example/'.$id))->succeeded([new Holiday($day, 'Fête', $day)], new DateTimeImmutable('2027-03-01'));
        $states->save($read('quebec', '2027-06-24'));
        $states->save($read('france', '2027-07-14'));
        $states->save($read('quebec', '2027-06-25'));

        self::assertSame('2027-06-25', $states->load('quebec')?->holidays[0]->firstDay);
        self::assertSame('2027-07-14', $states->load('france')?->holidays[0]->firstDay);
    }

    public function testThePurgeKeepsNinetyDays(): void
    {
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-02', '2027-03-02')))->id;
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-03-02', '2027-03-02', []);
        $purge = $this->service(AvailabilityPurge::class);

        // It ended on March 3 at midnight in Toronto.
        $this->clock()->modify('2027-05-31 22:00');
        self::assertSame(0, $purge->run()['absences']);
        $this->clock()->modify('2027-06-01 02:00');
        self::assertSame(['absences' => 1, 'dates' => 1], $purge->run());
        self::assertNull($this->service(AbsenceRepository::class)->get($id));
        self::assertSame([], $this->service(DateRepository::class)->between($this->ana->id, '2027-03-01', '2027-03-03'));
    }

    public function testAResourceRemovedTakesItsAbsencesAndForwardsNobody(): void
    {
        $connection = $this->service(EntityManagerInterface::class)->getConnection();

        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }

        $days = $this->days('2027-03-08', '2027-03-12');
        $this->absences()->record(new AbsenceDraft($this->bob->id, $days));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $days, forwardTo: $this->bob->id));
        $this->service(ResourceRepository::class)->remove($this->bob);
        $this->forget();

        $book = $this->service(AbsenceBook::class);
        self::assertSame([], $book->during($this->bob->id, $days));
        self::assertNull($book->during($this->ana->id, $days)[0]->forwardTo);
    }
}
