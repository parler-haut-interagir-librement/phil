<?php

declare(strict_types=1);

namespace Phil\Checkin\Tests\Unit\Report;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Checkin\CheckIn;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\Checkin\Report\PassReport;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PassReport::class)]
final class PassReportTest extends TestCase
{
    private const array WEEKEND = ['2026-07-10', '2026-07-11', '2026-07-12'];

    private int $scans = 0;

    private function zone(): DateTimeZone
    {
        return new DateTimeZone('America/Toronto');
    }

    private function checkIn(string $pass, string $at, ScanOutcome $outcome = ScanOutcome::Admitted): CheckIn
    {
        $moment = new DateTimeImmutable($at, $this->zone());
        $direction = ScanOutcome::CheckedOut === $outcome ? Direction::Out : Direction::In;

        return CheckIn::restore(ScanId::of('s'.++$this->scans), $pass, CheckpointId::of('gate'), $direction, $outcome, DeviceId::of('d1'), $moment, $moment, $outcome->changesAttendance() ? $this->scans : null);
    }

    public function testEachPassIsFollowedDayByDay(): void
    {
        $report = PassReport::of(['P-1', 'P-2', 'P-3', 'P-4'], ['2026-07-12', '2026-07-10', '2026-07-11', '2026-07-10'], $this->zone(), [
            $this->checkIn('P-1', '2026-07-10 18:00'),
            $this->checkIn('P-1', '2026-07-10 21:00'),
            $this->checkIn('P-1', '2026-07-11 10:00'),
            $this->checkIn('P-1', '2026-07-12 23:59:59'),
            $this->checkIn('P-2', '2026-07-12 00:00'),
            $this->checkIn('P-2', '2026-07-11 09:00', ScanOutcome::AlreadyAdmitted),
            $this->checkIn('P-2', '2026-07-11 09:30', ScanOutcome::CheckedOut),
            $this->checkIn('P-3', '2026-07-09 23:59:59'),
            $this->checkIn('P-3', '2026-07-13 00:00'),
            $this->checkIn('D-1', '2026-07-11 10:00'),
        ]);

        self::assertSame(self::WEEKEND, $report->days);
        self::assertSame(['P-1' => self::WEEKEND, 'P-2' => ['2026-07-12'], 'P-3' => [], 'P-4' => []], $report->daysByPass);
        self::assertSame(['2026-07-10' => 1, '2026-07-11' => 1, '2026-07-12' => 2], $report->passesByDay());
        self::assertSame([0 => 2, 1 => 1, 2 => 0, 3 => 1], $report->passesByDaysCome());
        self::assertSame(['P-1'], $report->everyDay());
        self::assertSame(['P-3', 'P-4'], $report->never());
        self::assertSame(2, $report->admissionsOutside, 'the evening before and the morning after');
    }

    public function testTheDaysOfAPassAreInOrderWhateverTheOrderOfItsScans(): void
    {
        $report = PassReport::of(['P-1'], self::WEEKEND, $this->zone(), [$this->checkIn('P-1', '2026-07-12 10:00'), $this->checkIn('P-1', '2026-07-10 10:00')]);

        self::assertSame(['P-1' => ['2026-07-10', '2026-07-12']], $report->daysByPass);
    }

    public function testTheDayIsTheOneOfTheEventsTimeZone(): void
    {
        $lateNight = $this->checkIn('P-1', '2026-07-10 23:30');

        self::assertSame(['P-1' => ['2026-07-10']], PassReport::of(['P-1'], self::WEEKEND, $this->zone(), [$lateNight])->daysByPass);
        self::assertSame(['P-1' => ['2026-07-11']], PassReport::of(['P-1'], self::WEEKEND, new DateTimeZone('UTC'), [$lateNight])->daysByPass);
    }

    public function testNumericIdentifiersStayIdentifiers(): void
    {
        $report = PassReport::of(['42', '7'], self::WEEKEND, $this->zone(), [$this->checkIn('42', '2026-07-11 12:00')]);

        self::assertSame(['7'], $report->never());
        self::assertSame([], $report->everyDay());
        self::assertSame([0 => 1, 1 => 1, 2 => 0, 3 => 0], $report->passesByDaysCome());
    }

    public function testAReportWithoutPassesCountsNothing(): void
    {
        $report = PassReport::of([], ['2026-07-10'], $this->zone(), [$this->checkIn('P-1', '2026-07-10 12:00')]);

        self::assertSame([[], ['2026-07-10' => 0], [0 => 0, 1 => 0], 0], [$report->daysByPass, $report->passesByDay(), $report->passesByDaysCome(), $report->admissionsOutside]);
    }

    public function testThirtyOneDaysAtMost(): void
    {
        $month = array_map(static fn (int $day): string => \sprintf('2026-07-%02d', $day), range(1, 31));

        self::assertCount(31, PassReport::of(['P-1'], $month, $this->zone(), [])->days);

        $this->expectException(InvalidCheckin::class);
        $this->expectExceptionMessageIsOrContains('A report of passes covers 1 to 31 days.');

        PassReport::of(['P-1'], [...$month, '2026-08-01'], $this->zone(), []);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'no day' => [['P-1'], [], 'A report of passes covers 1 to 31 days.'];
        yield 'a day of another form' => [['P-1'], ['10/07/2026'], 'A day of a report of passes is a date, "2026-07-10".'];
        yield 'a day that does not exist' => [['P-1'], ['2026-02-30'], 'A day of a report of passes is a date, "2026-07-10".'];
        yield 'a day with a time' => [['P-1'], ['2026-07-10 12:00'], 'A day of a report of passes is a date, "2026-07-10".'];
        yield 'an empty pass' => [[''], ['2026-07-10'], 'A pass is a credential identifier, 1 to 128 printable ASCII characters.'];
        yield 'a pass with a space' => [['P 1'], ['2026-07-10'], 'A pass is a credential identifier, 1 to 128 printable ASCII characters.'];
    }

    /**
     * @param list<string> $passes
     * @param list<string> $days
     */
    #[DataProvider('invalid')]
    public function testWhatAReportRefuses(array $passes, array $days, string $message): void
    {
        $this->expectException(InvalidCheckin::class);
        $this->expectExceptionMessageIsOrContains($message);

        PassReport::of($passes, $days, $this->zone(), []);
    }
}
