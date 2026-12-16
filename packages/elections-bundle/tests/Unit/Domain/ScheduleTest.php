<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Schedule::class)]
#[CoversClass(ElectionPhase::class)]
final class ScheduleTest extends TestCase
{
    use AssertsThrown;

    public function testTheInstantsAreKeptInUtc(): void
    {
        $schedule = Schedule::of(
            new DateTimeImmutable('2026-12-05 00:00:00 America/Toronto'),
            new DateTimeImmutable('2026-12-10 00:00:00 America/Toronto'),
            new DateTimeImmutable('2026-12-10 00:00:00 America/Toronto'),
            new DateTimeImmutable('2026-12-15 00:00:00 Asia/Kathmandu'),
        );

        self::assertSame('2026-12-05 05:00:00 UTC', $schedule->nominationsOpenAt->format('Y-m-d H:i:s T'));
        self::assertSame('2026-12-10 05:00:00 UTC', $schedule->nominationsCloseAt->format('Y-m-d H:i:s T'));
        self::assertSame('2026-12-10 05:00:00 UTC', $schedule->votingOpensAt->format('Y-m-d H:i:s T'));
        self::assertSame('2026-12-14 18:15:00 UTC', $schedule->votingClosesAt->format('Y-m-d H:i:s T'));
    }

    public function testTheInstantsAreInOrder(): void
    {
        $at = static fn (string $day): DateTimeImmutable => new DateTimeImmutable('2026-12-'.$day.' 00:00:00 UTC');

        foreach ([['05', '05', '12', '15'], ['05', '04', '12', '15'], ['05', '10', '09', '15'], ['05', '10', '12', '12'], ['05', '10', '12', '11']] as [$a, $b, $c, $d]) {
            self::assertThrown(InvalidElection::class, 'The nominations open, then close no later than the ballot opens, which closes last.', static fn (): Schedule => Schedule::of($at($a), $at($b), $at($c), $at($d)));
        }
    }

    public function testAnElectionRunsAYearAtMost(): void
    {
        $open = new DateTimeImmutable('2026-12-05 00:00:00 UTC');

        self::assertSame('2027-12-05', Schedule::of($open, $open->modify('+1 day'), $open->modify('+2 days'), $open->modify('+1 year'))->votingClosesAt->format('Y-m-d'));
        self::assertThrown(InvalidElection::class, 'An election runs a year at most, from the opening of its nominations to the closing of its ballot.', static fn (): Schedule => Schedule::of($open, $open->modify('+1 day'), $open->modify('+2 days'), $open->modify('+1 year +1 second')));
    }

    public function testWhenEachPhaseEnds(): void
    {
        $schedule = Schedule::of(
            new DateTimeImmutable('2026-12-05 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-10 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-12 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-15 00:00:00 UTC'),
        );

        self::assertSame($schedule->nominationsOpenAt, $schedule->endOf(ElectionPhase::Scheduled));
        self::assertSame($schedule->nominationsCloseAt, $schedule->endOf(ElectionPhase::Nominations));
        self::assertSame($schedule->votingOpensAt, $schedule->endOf(ElectionPhase::Questionnaire));
        self::assertSame($schedule->votingClosesAt, $schedule->endOf(ElectionPhase::Voting));

        self::assertSame($schedule->votingOpensAt, $schedule->endOf(ElectionPhase::Questionnaire, true));
        self::assertSame($schedule->votingOpensAt, $schedule->endOf(ElectionPhase::Primary));
        self::assertFalse($schedule->hasPrimary());
        self::assertNull($schedule->primaryOpensAt);
        self::assertNull($schedule->finalists);

        foreach ([ElectionPhase::Draft, ElectionPhase::Counting, ElectionPhase::Published, ElectionPhase::Cancelled] as $phase) {
            self::assertNull($schedule->endOf($phase));
        }
    }

    public function testAPrimaryRunsFromItsOpeningToTheBallot(): void
    {
        $schedule = Schedule::of(
            new DateTimeImmutable('2026-12-05 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-10 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-12 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-15 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-10 19:00:00 America/Toronto'),
            3,
        );

        self::assertTrue($schedule->hasPrimary());
        self::assertSame('2026-12-11 00:00:00 UTC', $schedule->primaryOpensAt?->format('Y-m-d H:i:s T'));
        self::assertSame(3, $schedule->finalists);
        self::assertSame($schedule->primaryOpensAt, $schedule->endOf(ElectionPhase::Questionnaire));
        self::assertSame($schedule->votingOpensAt, $schedule->endOf(ElectionPhase::Questionnaire, true));
        self::assertSame($schedule->votingOpensAt, $schedule->endOf(ElectionPhase::Primary));
    }

    public function testAPrimaryOpensBetweenTheNominationsAndTheBallot(): void
    {
        $at = static fn (string $instant): DateTimeImmutable => new DateTimeImmutable('2026-12-'.$instant.' UTC');
        $of = static fn (?string $primary, ?int $finalists = 3): Schedule => Schedule::of($at('05 00:00:00'), $at('10 00:00:00'), $at('12 00:00:00'), $at('15 00:00:00'), null === $primary ? null : $at($primary), $finalists);

        self::assertEquals($at('10 00:00:00'), $of('10 00:00:00')->primaryOpensAt);
        self::assertEquals($at('11 23:59:59'), $of('11 23:59:59')->primaryOpensAt);
        self::assertThrown(InvalidElection::class, 'A primary opens once the nominations close, and before the ballot opens.', static fn (): Schedule => $of('09 23:59:59'));
        self::assertThrown(InvalidElection::class, 'A primary opens once the nominations close, and before the ballot opens.', static fn (): Schedule => $of('12 00:00:00'));
        self::assertThrown(InvalidElection::class, 'A primary is given both the instant it opens and the finalists it keeps.', static fn (): Schedule => $of('11 00:00:00', null));
        self::assertThrown(InvalidElection::class, 'A primary is given both the instant it opens and the finalists it keeps.', static fn (): Schedule => $of(null));
        self::assertFalse($of(null, null)->hasPrimary());
    }

    public function testAPrimaryKeepsTwoToAHundredFinalists(): void
    {
        $at = static fn (string $day): DateTimeImmutable => new DateTimeImmutable('2026-12-'.$day.' 00:00:00 UTC');
        $of = static fn (int $finalists): Schedule => Schedule::of($at('05'), $at('10'), $at('12'), $at('15'), $at('11'), $finalists);

        self::assertSame(2, $of(2)->finalists);
        self::assertSame(100, $of(100)->finalists);
        self::assertThrown(InvalidElection::class, 'A primary keeps 2 to 100 finalists, not 1.', static fn (): Schedule => $of(1));
        self::assertThrown(InvalidElection::class, 'A primary keeps 2 to 100 finalists, not 101.', static fn (): Schedule => $of(101));
    }

    public function testWhatEachPhaseAllows(): void
    {
        self::assertSame(
            ['draft', 'scheduled'],
            array_values(array_map(static fn (ElectionPhase $phase): string => $phase->value, array_filter(ElectionPhase::cases(), static fn (ElectionPhase $phase): bool => $phase->isEditable()))),
        );
        self::assertSame(
            ['nominations', 'questionnaire'],
            array_values(array_map(static fn (ElectionPhase $phase): string => $phase->value, array_filter(ElectionPhase::cases(), static fn (ElectionPhase $phase): bool => $phase->keepsCandidaciesOpen()))),
        );
        self::assertSame(
            ['published', 'cancelled'],
            array_values(array_map(static fn (ElectionPhase $phase): string => $phase->value, array_filter(ElectionPhase::cases(), static fn (ElectionPhase $phase): bool => $phase->isOver()))),
        );
    }
}
