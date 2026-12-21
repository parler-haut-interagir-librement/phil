<?php

declare(strict_types=1);

namespace Phil\Shifts\Tests\Unit\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Event\ShiftCompleted;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Hours\Completions;
use Phil\Shifts\Hours\HoursReport;
use Phil\Shifts\Hours\Occurrence;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Hours\ReportLine;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\Shifts\Roster\Roster;
use Phil\Shifts\Shift\Shift;
use Phil\Shifts\Shift\ShiftKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HoursReport::class)]
#[CoversClass(ReportLine::class)]
#[CoversClass(Completions::class)]
#[CoversClass(ShiftCompleted::class)]
#[CoversClass(Shift::class)]
final class HoursReportTest extends TestCase
{
    private DateTimeZone $toronto;

    protected function setUp(): void
    {
        $this->toronto = new DateTimeZone('America/Toronto');
    }

    public function testTheNightShiftAndItsPunchesAfterMidnightBelongToTheEveningItStarted(): void
    {
        $night = $this->roster('night-desk', '2026-11-27 22:00', '2026-11-28 02:00', ['ada' => PlaceStatus::Confirmed, 'bob' => PlaceStatus::Confirmed], 150);
        $morning = $this->roster('morning', '2026-11-28 09:00', '2026-11-28 10:00', ['ada' => PlaceStatus::Confirmed]);
        $punches = [
            Punch::at($night->shift, 'ada', $this->toronto, '00:45', '02:00'),
            Punch::at($night->shift, 'ada', $this->toronto, '22:00', '00:15'),
            Punch::at($night->shift, 'bob', $this->toronto, '22:00', '02:00'),
        ];

        $report = HoursReport::of('ada', [$morning, $night], $punches, $this->toronto, new DateTimeImmutable('2026-11-29T00:00:00Z'));

        self::assertSame('ada', $report->volunteer);
        self::assertSame('America/Toronto', $report->zone);
        self::assertCount(2, $report->lines);
        [$first, $second] = $report->lines;
        self::assertSame('night-desk', $first->shiftId);
        self::assertSame('Desk', $first->title);
        self::assertSame('2026-11-27', $first->serviceDate);
        self::assertSame('2026-11-28T03:00:00+00:00', $first->startsAt->format('c'));
        self::assertSame('2026-11-28T07:00:00+00:00', $first->endsAt->format('c'));
        self::assertSame(240, $first->scheduledMinutes);
        self::assertSame(210, $first->punchedMinutes);
        self::assertSame(210, $first->servedMinutes);
        self::assertSame(315, $first->weightedMinutes);
        self::assertSame([$punches[1], $punches[0]], $first->punches);
        self::assertSame('morning', $second->shiftId);
        self::assertSame('2026-11-28', $second->serviceDate);
        self::assertNull($second->punchedMinutes);
        self::assertSame(60, $second->servedMinutes);
        self::assertSame([], $second->punches);
        self::assertSame(300, $report->scheduledMinutes);
        self::assertSame(270, $report->servedMinutes);
        self::assertSame(375, $report->weightedMinutes);
        self::assertSame([], $report->unmatched);
    }

    public function testTheHourRepeatedIsServedOnce(): void
    {
        $relay = $this->roster('relay', '2026-11-01 00:00', '2026-11-01 03:00', ['ada' => PlaceStatus::Confirmed]);
        $ninety = Punch::at($relay->shift, 'ada', $this->toronto, '01:15', '01:45', Occurrence::Earlier, Occurrence::Later);
        $now = new DateTimeImmutable('2026-11-02T00:00:00Z');

        $line = HoursReport::of('ada', [$relay], [$ninety], $this->toronto, $now)->lines[0];
        self::assertSame(240, $line->scheduledMinutes);
        self::assertSame(90, $line->servedMinutes);

        $corrected = Punch::at($relay->shift, 'ada', $this->toronto, '01:15', '01:45');
        self::assertSame(30, HoursReport::of('ada', [$relay], [$corrected], $this->toronto, $now)->lines[0]->servedMinutes);
        self::assertSame(240, HoursReport::of('ada', [$relay], [], $this->toronto, $now)->servedMinutes);
    }

    public function testOnlyTheShiftsHeldAndOverAreReported(): void
    {
        $held = $this->roster('held', '2026-11-28 09:00', '2026-11-28 10:00', ['ada' => PlaceStatus::Confirmed]);
        $reserve = $this->roster('reserve', '2026-11-28 11:00', '2026-11-28 12:00', ['ada' => PlaceStatus::Reserve]);
        $later = $this->roster('later', '2026-11-28 13:00', '2026-11-28 14:00', ['ada' => PlaceStatus::Confirmed]);
        $stray = Punch::at($reserve->shift, 'ada', $this->toronto, '11:00', '11:30');
        $early = Punch::at($later->shift, 'ada', $this->toronto, '13:00', '13:20');
        $first = Punch::at($held->shift, 'ada', $this->toronto, '08:00', '08:30');
        $rosters = [$later, $reserve, $held];
        $ids = static fn (HoursReport $report): array => array_map(static fn (ReportLine $line): string => $line->shiftId, $report->lines);

        $before = HoursReport::of('ada', $rosters, [$stray, $early, $first], $this->toronto, new DateTimeImmutable('2026-11-28T13:59:00-05:00'));
        self::assertSame(['held'], $ids($before));
        self::assertSame(30, $before->lines[0]->servedMinutes);
        self::assertSame('2026-11-28', $before->lines[0]->serviceDate);
        self::assertSame([$stray, $early], $before->unmatched);

        $atEnd = HoursReport::of('ada', $rosters, [$stray, $early, $first], $this->toronto, new DateTimeImmutable('2026-11-28T14:00:00-05:00'));
        self::assertSame(['held', 'later'], $ids($atEnd));
        self::assertSame(20, $atEnd->lines[1]->servedMinutes);
        self::assertSame([$stray], $atEnd->unmatched);
    }

    public function testTheReportCoversTheDaysAsked(): void
    {
        $friday = $this->roster('friday', '2026-11-27 22:00', '2026-11-28 02:00', ['ada' => PlaceStatus::Confirmed]);
        $saturday = $this->roster('saturday', '2026-11-28 22:00', '2026-11-29 02:00', ['ada' => PlaceStatus::Confirmed]);
        $sunday = $this->roster('sunday', '2026-11-29 10:00', '2026-11-29 11:00', ['ada' => PlaceStatus::Confirmed]);
        $other = $this->roster('other', '2026-11-28 10:00', '2026-11-28 11:00', []);
        $strayFriday = Punch::at($other->shift, 'ada', $this->toronto, '08:00', '08:30');
        $strayLate = new Punch('other', 'ada', new DateTimeImmutable('2026-11-30T10:00:00-05:00'), new DateTimeImmutable('2026-11-30T11:00:00-05:00'));
        $rosters = [$friday, $saturday, $sunday, $other];
        $now = new DateTimeImmutable('2026-12-01T00:00:00Z');

        $ids = static fn (HoursReport $report): array => array_map(static fn (ReportLine $line): string => $line->shiftId, $report->lines);
        self::assertSame(['saturday'], $ids(HoursReport::of('ada', $rosters, [], $this->toronto, $now, '2026-11-28', '2026-11-28')));
        self::assertSame(['saturday', 'sunday'], $ids(HoursReport::of('ada', $rosters, [], $this->toronto, $now, '2026-11-28')));
        self::assertSame(['friday', 'saturday'], $ids(HoursReport::of('ada', $rosters, [], $this->toronto, $now, null, '2026-11-28')));
        self::assertSame(['friday', 'saturday', 'sunday'], $ids(HoursReport::of('ada', $rosters, [], $this->toronto, $now)));
        self::assertSame([$strayFriday], HoursReport::of('ada', $rosters, [$strayLate, $strayFriday], $this->toronto, $now, '2026-11-28', '2026-11-29')->unmatched);
        self::assertSame([$strayFriday, $strayLate], HoursReport::of('ada', $rosters, [$strayLate, $strayFriday], $this->toronto, $now)->unmatched);
        self::assertSame([], HoursReport::of('bob', $rosters, [$strayLate], $this->toronto, $now)->unmatched);

        try {
            HoursReport::of('ada', [], [], $this->toronto, $now, '2026-11-31');
            self::fail('A day that does not exist was taken.');
        } catch (InvalidShift) {
            self::addToAssertionCount(1);
        }

        try {
            HoursReport::of('ada', [], [], $this->toronto, $now, null, '2026-13-01');
            self::fail('A day that does not exist was taken.');
        } catch (InvalidShift) {
            self::addToAssertionCount(1);
        }

        $this->expectException(InvalidShift::class);
        HoursReport::of(' ada', $rosters, [], $this->toronto, $now);
    }

    public function testTheShiftsCompletedOnceTheirWindowIsOver(): void
    {
        $night = $this->roster('night-desk', '2026-11-27 22:00', '2026-11-28 02:00', ['ada' => PlaceStatus::Confirmed, 'bob' => PlaceStatus::Confirmed, 'cy' => PlaceStatus::Reserve], 150);
        $punches = [
            Punch::at($night->shift, 'ada', $this->toronto, '22:00', '00:15'),
            Punch::at($night->shift, 'ada', $this->toronto, '00:45', '02:00'),
            new Punch('elsewhere', 'bob', new DateTimeImmutable('2026-11-28T03:00:00Z'), new DateTimeImmutable('2026-11-28T04:00:00Z')),
        ];

        self::assertSame([], Completions::of($night, $punches, new DateTimeImmutable('2026-11-28T06:59:00Z')));

        $completed = Completions::of($night, $punches, new DateTimeImmutable('2026-11-28T07:00:00Z'));
        self::assertEquals([
            new ShiftCompleted('night-desk', 'ada', 210, 315),
            new ShiftCompleted('night-desk', 'bob', 240, 360),
        ], $completed);
        self::assertSame('night-desk', $completed[0]->shiftId);
        self::assertSame('ada', $completed[0]->volunteerId);
        self::assertSame(210, $completed[0]->minutes);
        self::assertSame(315, $completed[0]->weightedMinutes);
    }

    public function testMinutesAreWeighedRoundedHalfUp(): void
    {
        $shift = new Shift('w', 'Desk', ShiftKind::Fixed, new DateTimeImmutable('2026-11-28T10:00:00Z'), new DateTimeImmutable('2026-11-28T11:00:00Z'), weight: 150);

        self::assertSame(2, $shift->weigh(1));
        self::assertSame(3, $shift->weigh(2));
        self::assertSame(0, $shift->weigh(0));
        self::assertSame(90, $shift->weightedMinutes());
    }

    /**
     * @param array<string, PlaceStatus> $places
     */
    private function roster(string $id, string $from, string $to, array $places, int $weight = 100): Roster
    {
        $at = new DateTimeImmutable('2026-11-01T00:00:00Z');
        $shift = new Shift($id, 'Desk', ShiftKind::Fixed, new DateTimeImmutable($from, $this->toronto), new DateTimeImmutable($to, $this->toronto), capacity: 5, reserve: 5, weight: $weight);

        return new Roster($shift, array_map(static fn (string $volunteer, PlaceStatus $status): Place => new Place($volunteer, $status, $at), array_keys($places), $places));
    }
}
