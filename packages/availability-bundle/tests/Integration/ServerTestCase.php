<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Availability\AbsenceReason;
use Phil\Availability\DateException;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\ValueObject\ListedAbsence;
use Phil\AvailabilityBundle\Tests\Functional\AbsencesTestCase;
use Phil\AvailabilityBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * The same services on a real server, and what only a server shows: its collations, its bounds, and requests in separate
 * processes that meet.
 */
abstract class ServerTestCase extends AbsencesTestCase
{
    /** The races run, each with another delay between the two requests. */
    private const int RACES = 6;

    protected function setUp(): void
    {
        $variable = TestKernel::SERVERS[$this->environment()];
        if (\in_array(getenv($variable), [false, ''], true)) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }
        parent::setUp();
    }

    /**
     * A reservation made while an absence is recorded is either told or refused, whichever comes first.
     */
    public function testAReservationThatMeetsAnAbsenceIsToldOrRefused(): void
    {
        for ($race = 0; $race < self::RACES; ++$race) {
            $resource = $this->resource('Room '.$race, null);
            [$absence, $booking] = $this->race([['absence', $resource->id], ['book', $resource->id]], 4000 * ($race - intdiv(self::RACES, 2)));

            if ('refused' === $booking) {
                self::assertSame('recorded', $absence);
            } else {
                self::assertStringStartsWith('booked ', $booking);
                self::assertSame(str_replace('booked', 'recorded', $booking), $absence);
            }
        }
    }

    public function testOfTwoChangesAtOnceTheSecondIsRefused(): void
    {
        for ($race = 0; $race < self::RACES; ++$race) {
            $recorded = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12')));
            $id = $recorded->id->toString();
            // To another resource, so that the two requests do not wait for the same lock.
            $answers = $this->race([['change', $this->ana->id, $id], ['change', $this->bob->id, $id]]);
            sort($answers);

            self::assertSame(['changed', 'conflict'], $answers);
        }
    }

    public function testTwoPeopleAwayWhoNameEachOtherAreBothRecorded(): void
    {
        for ($race = 0; $race < self::RACES; ++$race) {
            self::assertSame(['recorded', 'recorded'], $this->race([['forward', $this->ana->id, $this->bob->id], ['forward', $this->bob->id, $this->ana->id]]));
        }
    }

    public function testTwoProcessesSaveTheSameFeed(): void
    {
        for ($race = 0; $race < self::RACES; ++$race) {
            self::assertSame(['saved', 'saved'], $this->race([['feed', 'feed-'.$race], ['feed', 'feed-'.$race]]));
            self::assertCount(1, $this->service(FeedStates::class)->load('feed-'.$race)->holidays ?? []);
        }
    }

    public function testTheLargestFeedIsKeptWhole(): void
    {
        $holidays = [];

        for ($number = 0; $number < HolidayCalendar::MAX_HOLIDAYS; ++$number) {
            $holidays[] = new Holiday(str_pad((string) $number, 255, 'k'), str_repeat('é', Holiday::MAX_NAME_LENGTH), '2027-06-24');
        }

        $states = $this->service(FeedStates::class);
        $state = FeedState::of(new HolidayFeed('quebec', 'https://calendar.example/'))->succeeded($holidays, $this->at('2027-03-01'));
        $states->save($state);
        // The same again: MySQL counts no row changed.
        $states->save($state);

        self::assertEquals($state->toArray(), $states->load('quebec')?->toArray());
    }

    public function testAPersonIsComparedByteByByte(): void
    {
        $this->resource('Other Ana', 'Ana');
        $this->resource('Anà', 'anà');

        self::assertSame([$this->ana->id], $this->service(ResourcePeople::class)->resourcesOf('ana'));
        self::assertSame([], $this->service(ResourcePeople::class)->resourcesOf('ana '));
        self::assertSame([], $this->service(ResourcePeople::class)->resourcesOf('ANA'));
    }

    public function testTheIdentifiersAreBinaryOnMySql(): void
    {
        $connection = $this->connection();

        if (!$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::assertNull($connection->fetchOne("SELECT collation_name FROM information_schema.columns WHERE table_name = 'phil_availability_resource' AND column_name = 'person'"));

            return;
        }

        self::assertSame(
            ['phil_availability_feed.feed', 'phil_availability_resource.person'],
            $connection->fetchFirstColumn("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'phil\\_availability\\_%' AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY 1"),
        );
    }

    /**
     * Otherwise every migration an application generates would alter the same columns again.
     */
    public function testTheTablesCreatedAreThoseOfTheMapping(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        // The database may be shared with the tests of other packages.
        $entityManager->getConnection()->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => str_starts_with($name, 'phil_availability_'));
        $metadata = array_values(array_filter($entityManager->getMetadataFactory()->getAllMetadata(), static fn (ClassMetadata $class): bool => str_starts_with($class->getTableName(), 'phil_availability_')));

        self::assertCount(4, $metadata);
        self::assertSame([], new SchemaTool($entityManager)->getUpdateSchemaSql($metadata));
    }

    public function testAnAbsenceIsReadBackAsItWasGiven(): void
    {
        $note = str_repeat('é', StoredAbsence::PUBLIC_NOTE_LENGTH);
        $private = str_repeat('🎲', 1000);
        $days = $this->days('2027-03-14', '2027-11-07');
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $days, AbsenceReason::Leave, true, $note, $private, $this->bob->id))->id;
        $this->forget();
        $read = $this->service(AbsenceRepository::class)->get($id)?->toAbsence();

        self::assertNotNull($read);
        self::assertSame([$days->from, $days->until], [$read->interval->from, $read->interval->until]);
        self::assertSame([AbsenceReason::Leave, true, $note, $private, $this->bob->id], [$read->reason, $read->showsReason, $read->publicNote, $read->privateNote, $read->forwardTo]);
    }

    public function testTheListsCountTheReservationsToMove(): void
    {
        $this->reservations()->book($this->ana->id, $this->at('2027-03-10 10:00'), $this->at('2027-03-10 11:00'));
        $this->reservations()->hold($this->ana->id, $this->at('2027-03-11 10:00'), $this->at('2027-03-11 11:00'));
        $later = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12')))->id;
        $now = $this->absences()->record(new AbsenceDraft($this->bob->id, $this->days('2027-02-28', '2027-03-02')))->id;
        $over = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-02-01', '2027-02-02')))->id;
        $stored = $this->service(AbsenceRepository::class);
        $clock = $this->at('2027-03-01 12:00');
        $listed = static fn (ListedAbsence $line): array => [$line->absence->id()->toString(), $line->overlapped];

        self::assertSame([[$now->toString(), 0], [$later->toString(), 2]], array_map($listed, $stored->page(null, $clock, false, 0, 50)));
        self::assertSame([[$later->toString(), 2]], array_map($listed, $stored->page(null, $clock, false, 1, 50)));
        self::assertSame([[$over->toString(), 0]], array_map($listed, $stored->page([$this->ana->id], $clock, true, 0, 50)));
        self::assertSame([2, 1, 0, 0], [$stored->count(null, $clock, false), $stored->count([$this->ana->id], $clock, true), $stored->count([$this->bob->id], $clock, true), $stored->count([], $clock, false)]);
        // A hold whose time is over keeps nothing.
        self::assertSame([[$later->toString(), 1]], array_map($listed, $stored->page([$this->ana->id], $clock->modify('+1 day'), false, 0, 50)));
    }

    public function testTheHoursOfADaySetTwiceAreKeptOnce(): void
    {
        $dates = $this->service(SpecialDates::class);
        $dates->set($this->ana->id, '2027-12-24', '2027-12-26', [[540, 720]]);
        $this->forget();
        $dates->set($this->ana->id, '2027-12-25', '2027-12-25', [[1200, 1560]]);
        $this->forget();

        self::assertSame(['2027-12-24' => [[540, 720]], '2027-12-25' => [[1200, 1560]], '2027-12-26' => [[540, 720]]], array_column($this->exceptions(), 'hours', 'day'));
    }

    /**
     * @return list<DateException>
     */
    private function exceptions(): array
    {
        return $this->service(DateRepository::class)->exceptions($this->ana->id, '2027-12-01', '2027-12-31');
    }

    private function connection(): Connection
    {
        return $this->service(EntityManagerInterface::class)->getConnection();
    }

    /**
     * Runs two requests at the same moment, each in its own process.
     *
     * @param array{list<string>, list<string>} $requests
     * @param int                               $delay    of the second, in microseconds, or of the first when negative
     *
     * @return array{string, string} what each one answered
     */
    private function race(array $requests, int $delay = 0): array
    {
        $processes = [];

        foreach ($requests as $index => $request) {
            $input = new InputStream();
            $process = new Process([\PHP_BINARY, __DIR__.'/request.php', $this->environment(), ...$request], input: $input, timeout: 300);
            $process->start();
            $processes[] = [$process, $input, max(0, 0 === $index ? -$delay : $delay)];
        }

        foreach ($processes as [$process]) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        foreach ($processes as [, $input, $wait]) {
            $input->write($wait."\n");
            $input->close();
        }

        // A process receives its input only while it is polled: waiting for one, then for the other, would run them in turn.
        do {
            usleep(100);
            $running = array_filter($processes, static fn (array $started): bool => $started[0]->isRunning());
        } while ([] !== $running);

        $answers = array_map(static fn (array $started): string => trim(str_replace('ready', '', $started[0]->getOutput()).$started[0]->getErrorOutput()), $processes);

        return [$answers[0], $answers[1]];
    }
}
