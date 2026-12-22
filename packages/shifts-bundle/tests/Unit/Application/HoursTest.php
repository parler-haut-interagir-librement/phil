<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Event\ShiftCompleted;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Hours\LocalTime;
use Phil\Shifts\Hours\Occurrence;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\PlaceStatus;
use Phil\Shifts\Roster\Roster;
use Phil\Shifts\Shift\Shift;
use Phil\Shifts\Shift\ShiftKind;
use Phil\ShiftsBundle\Application\Exception\RequestRefused;
use Phil\ShiftsBundle\Application\Hours;
use Phil\ShiftsBundle\Infrastructure\Console\CompletionsCommand;
use Phil\ShiftsBundle\Infrastructure\Doctrine\DbalPunchRepository;
use Phil\ShiftsBundle\Infrastructure\Doctrine\DbalRosterRepository;
use Phil\ShiftsBundle\Infrastructure\Doctrine\Json;
use Phil\ShiftsBundle\Infrastructure\Doctrine\ShiftsTables;
use Phil\ShiftsBundle\Tests\Fixtures\RacingPunchRepository;
use Phil\ShiftsBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(Hours::class)]
#[CoversClass(DbalPunchRepository::class)]
#[CoversClass(DbalRosterRepository::class)]
#[CoversClass(CompletionsCommand::class)]
#[CoversClass(Json::class)]
#[CoversClass(ShiftsTables::class)]
final class HoursTest extends TestCase
{
    private const string TORONTO = 'America/Toronto';

    public function testTheNightShiftIsReportedOnTheEveningItStartedWithItsPunchesAfterMidnight(): void
    {
        $stage = $this->planned($this->night());
        $stage->clock->modify('2026-11-28 08:00:00');

        $late = $stage->hours->punch('night-desk', 'ada', '00:45', '02:00', 'grace');
        $first = $stage->hours->punch('night-desk', 'ada', '22:00', '00:15', 'grace');
        self::assertInstanceOf(Punch::class, $first);
        self::assertNull($stage->hours->punch('night-desk', 'ada', '22:00', '00:15', 'olga'));
        self::assertSame([['grace']], $stage->connection->fetchAllNumeric('SELECT DISTINCT recorded_by FROM '.ShiftsTables::PUNCHES));
        self::assertSame([['2026-11-28 03:00:00', '2026-11-28 05:15:00'], ['2026-11-28 05:45:00', '2026-11-28 07:00:00']], $stage->connection->fetchAllNumeric('SELECT clocked_in, clocked_out FROM '.ShiftsTables::PUNCHES.' ORDER BY clocked_in'));
        self::assertEquals([$first, $late], $stage->hours->ofShift('night-desk'));

        $report = $stage->hours->report('ada');
        self::assertSame(self::TORONTO, $report->zone);
        self::assertSame('2026-11-27', $report->lines[0]->serviceDate);
        self::assertSame(240, $report->scheduledMinutes);
        self::assertSame(210, $report->servedMinutes);
        self::assertSame(315, $report->weightedMinutes);
        self::assertSame([], $stage->hours->report('ada', '2026-11-28')->lines);
        self::assertCount(1, $stage->hours->report('ada', '2026-11-27', '2026-11-27')->lines);
        self::assertSame(240, $stage->hours->report('bob')->servedMinutes);

        self::assertNotNull($late);
        self::assertTrue($stage->hours->forget('night-desk', 'ada', $late->clockedIn));
        self::assertFalse($stage->hours->forget('night-desk', 'ada', $late->clockedIn));
        self::assertSame(135, $stage->hours->report('ada')->servedMinutes);
    }

    public function testTheRelayDuringTheRepeatedHourIsKeptWithItsOccurrence(): void
    {
        $toronto = new DateTimeZone(self::TORONTO);
        $stage = $this->planned(new Shift('relay', 'Relay', ShiftKind::Fixed, new DateTimeImmutable('2026-11-01 00:00', $toronto), new DateTimeImmutable('2026-11-01 03:00', $toronto), capacity: 2));
        $stage->clock->modify('2026-11-02 00:00:00');

        $punch = $stage->hours->punch('relay', 'ada', '01:15', '01:45', 'grace', Occurrence::Earlier, Occurrence::Later);
        self::assertNotNull($punch);
        self::assertSame(90, $stage->hours->report('ada')->servedMinutes);
        $stored = $stage->hours->ofShift('relay')[0];
        self::assertSame(Occurrence::Later, LocalTime::occurrenceOf($stored->clockedOut, $toronto));
        self::assertSame('2026-11-01 01:45 -05:00', LocalTime::format($stored->clockedOut, $toronto));

        $stage->hours->forget('relay', 'ada', $punch->clockedIn);
        $stage->hours->punch('relay', 'ada', '01:15', '01:45', 'grace');
        self::assertSame(30, $stage->hours->report('ada')->servedMinutes);
    }

    public function testAPunchIsRefusedForWhoHeldNoPlaceOrBeforeItEnded(): void
    {
        $stage = $this->planned($this->night());
        $stage->rosters->plan(new Shift('pool', 'Pool', ShiftKind::Fixed, new DateTimeImmutable('2026-11-28T15:00:00Z'), new DateTimeImmutable('2026-11-28T16:00:00Z'), capacity: 1, reserve: 1));
        $stage->rosters->signUp('pool', 'ada', []);
        $stage->rosters->signUp('pool', 'cy', []);
        $stage->clock->modify('2026-11-28 05:00:00');

        $this->assertRefused(RequestRefused::UNKNOWN_SHIFT, static fn (): mixed => $stage->hours->punch('missing', 'ada', '22:00', '23:00', 'grace'));
        $this->assertRefused(ShiftRefused::NOT_ON_ROSTER, static fn (): mixed => $stage->hours->punch('night-desk', 'dan', '22:00', '23:00', 'grace'));
        $this->assertRefused(ShiftRefused::NOT_ON_ROSTER, static fn (): mixed => $stage->hours->punch('pool', 'cy', '10:00', '11:00', 'grace'));
        $this->assertRefused(RequestRefused::NOT_STARTED, static fn (): mixed => $stage->hours->punch('night-desk', 'ada', '22:00', '00:01', 'grace'));
        self::assertNotNull($stage->hours->punch('night-desk', 'ada', '22:00', '00:00', 'grace'));

        $this->expectException(InvalidShift::class);
        $stage->hours->punch('night-desk', 'bob', '22:00', '22:00:00', 'grace');
    }

    public function testEachShiftEndedIsCompletedOnceForWhoHeldAPlace(): void
    {
        $stage = $this->planned($this->night());
        $this->held($stage, new Shift('old', 'Old', ShiftKind::Fixed, new DateTimeImmutable('2026-10-01T10:00:00Z'), new DateTimeImmutable('2026-10-01T11:00:00Z')), 'ada');
        $this->held($stage, new Shift('edge', 'Edge', ShiftKind::Fixed, new DateTimeImmutable('2026-10-29T06:00:00Z'), new DateTimeImmutable('2026-10-29T06:59:00Z')), 'bob');
        $this->held($stage, new Shift('inside', 'Inside', ShiftKind::Fixed, new DateTimeImmutable('2026-10-29T06:00:00Z'), new DateTimeImmutable('2026-10-29T07:01:00Z')), 'cy');
        $stage->clock->modify('2026-11-28 06:59:00');
        $stage->hours->punch('night-desk', 'ada', '22:00', '01:30', 'grace');
        self::assertTrue($stage->punchRepository->add(new Punch('inside', 'cy', new DateTimeImmutable('2026-10-29T06:00:00Z'), new DateTimeImmutable('2026-10-29T07:00:00Z')), 'grace'));
        $stage->forget();

        self::assertEquals([new ShiftCompleted('inside', 'cy', 60, 60)], $stage->hours->complete());

        $stage->clock->modify('2026-11-28 07:00:00');
        $completed = $stage->hours->complete();
        self::assertEquals([new ShiftCompleted('night-desk', 'ada', 210, 315), new ShiftCompleted('night-desk', 'bob', 240, 360)], $completed);
        self::assertEquals([new ShiftCompleted('inside', 'cy', 60, 60), ...$completed], $stage->events());
        self::assertSame([], $stage->hours->complete());
        self::assertSame([['inside', '2026-11-28 06:59:00'], ['night-desk', '2026-11-28 07:00:00']], $stage->connection->fetchAllNumeric('SELECT shift_id, completed_at FROM '.ShiftsTables::COMPLETIONS.' ORDER BY shift_id'));

        $stage->rosterRepository->remove('night-desk');
        self::assertSame(['inside'], $stage->connection->fetchFirstColumn('SELECT shift_id FROM '.ShiftsTables::COMPLETIONS));
        self::assertSame(['inside'], $stage->connection->fetchFirstColumn('SELECT shift_id FROM '.ShiftsTables::PUNCHES));
    }

    public function testASecondRunAtOnceDoesNotDispatchAgain(): void
    {
        $stage = $this->planned($this->night());
        $stage->clock->modify('2026-11-28 08:00:00');
        self::assertTrue($stage->punchRepository->markCompleted('night-desk', $stage->clock->now()));
        self::assertFalse($stage->punchRepository->markCompleted('night-desk', $stage->clock->now()));

        $other = $this->planned($this->night());
        $this->held($other, new Shift('early', 'Early', ShiftKind::Fixed, new DateTimeImmutable('2026-11-27T12:00:00Z'), new DateTimeImmutable('2026-11-27T13:00:00Z')), 'cy');
        $other->clock->modify('2026-11-28 08:00:00');
        $other->forget();

        $racing = new Hours(new RacingPunchRepository($other->punchRepository, ['early']), $other->rosterRepository, $other->clock, self::TORONTO, $other);
        self::assertEquals([new ShiftCompleted('night-desk', 'ada', 240, 360), new ShiftCompleted('night-desk', 'bob', 240, 360)], $racing->complete());
        self::assertCount(2, $other->events());
    }

    public function testTheShiftsToCompleteAreBounded(): void
    {
        $stage = new Stage(timeZone: self::TORONTO);

        for ($shift = 0; $shift < 3; ++$shift) {
            $stage->rosters->plan(new Shift('s'.$shift, 'Desk', ShiftKind::Fixed, new DateTimeImmutable('2026-11-28T10:00:00Z'), new DateTimeImmutable(\sprintf('2026-11-28T11:0%d:00Z', 2 - $shift))));
        }

        $after = new DateTimeImmutable('2026-11-28T00:00:00Z');
        $until = new DateTimeImmutable('2026-11-29T00:00:00Z');
        self::assertSame(['s2', 's1'], array_map(static fn (Roster $roster): string => $roster->shift->id, $stage->punchRepository->toComplete($after, $until, 2)));
        self::assertSame(['s2'], array_map(static fn (Roster $roster): string => $roster->shift->id, $stage->punchRepository->toComplete($after, $until, 0)));
        self::assertSame(['s2', 's1', 's0'], array_map(static fn (Roster $roster): string => $roster->shift->id, $stage->punchRepository->toComplete($after, $until, Hours::COMPLETIONS)));
        self::assertSame(['s2', 's1'], array_map(static fn (Roster $roster): string => $roster->shift->id, $stage->punchRepository->toComplete($after, new DateTimeImmutable('2026-11-28T11:01:00Z'), 9)));
        self::assertSame(['s0'], array_map(static fn (Roster $roster): string => $roster->shift->id, $stage->punchRepository->toComplete(new DateTimeImmutable('2026-11-28T11:01:00Z'), $until, 9)));
    }

    public function testWithoutADispatcherTheCompletionsAreStillGiven(): void
    {
        $stage = $this->planned($this->night());
        $stage->clock->modify('2026-11-28 08:00:00');

        $quiet = new Hours($stage->punchRepository, $stage->rosterRepository, $stage->clock);

        self::assertCount(2, $quiet->complete());
        self::assertSame([], $quiet->complete());
    }

    public function testAVolunteerClockedInAtTheSameInstantOnTwoShiftsKeepsBoth(): void
    {
        $stage = new Stage();
        $in = new DateTimeImmutable('2026-11-28T10:00:00Z');

        self::assertTrue($stage->punchRepository->add(new Punch('desk', 'ada', $in, $in->modify('+1 hour')), 'grace'));
        self::assertTrue($stage->punchRepository->add(new Punch('cloakroom', 'ada', $in, $in->modify('+1 hour')), 'grace'));
        self::assertTrue($stage->punchRepository->add(new Punch('desk', 'bob', $in, $in->modify('+1 hour')), 'grace'));
        self::assertFalse($stage->punchRepository->add(new Punch('desk', 'ada', $in, $in->modify('+2 hours')), 'grace'));
        self::assertCount(2, $stage->punchRepository->ofVolunteer('ada'));

        $stage->punchRepository->eraseVolunteer('ada');
        self::assertSame([], $stage->punchRepository->ofVolunteer('ada'));
        self::assertSame(['bob'], array_map(static fn (Punch $punch): string => $punch->volunteer, $stage->punchRepository->ofShift('desk')));
    }

    public function testTheCommandSaysHowManyWereCompleted(): void
    {
        $stage = $this->planned($this->night());
        $stage->clock->modify('2026-11-28 08:00:00');

        $tester = new CommandTester(new CompletionsCommand($stage->hours));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 completed.', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 completed.', $tester->getDisplay());
    }

    private function night(): Shift
    {
        $toronto = new DateTimeZone(self::TORONTO);

        return new Shift('night-desk', 'Night desk', ShiftKind::Fixed, new DateTimeImmutable('2026-11-27 22:00', $toronto), new DateTimeImmutable('2026-11-28 02:00', $toronto), capacity: 2, weight: 150);
    }

    private function held(Stage $stage, Shift $shift, string $volunteer): void
    {
        self::assertTrue($stage->rosterRepository->add(new Roster($shift, [new Place($volunteer, PlaceStatus::Confirmed, $shift->startsAt)])));
    }

    private function planned(Shift $shift): Stage
    {
        $stage = new Stage(timeZone: self::TORONTO);
        self::assertTrue($stage->rosterRepository->add(new Roster($shift, [new Place('ada', PlaceStatus::Confirmed, $shift->startsAt), new Place('bob', PlaceStatus::Confirmed, $shift->startsAt)])));

        return $stage;
    }

    /**
     * @param Closure(): mixed $operation
     */
    private function assertRefused(string $reason, Closure $operation): void
    {
        try {
            $operation();
            self::fail('The operation was not refused.');
        } catch (RequestRefused|ShiftRefused $refused) {
            self::assertSame($reason, $refused->reason);
        }
    }
}
