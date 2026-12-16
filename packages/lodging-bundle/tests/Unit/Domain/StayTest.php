<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\IntakePolicy;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Stay::class)]
#[CoversClass(IntakePolicy::class)]
#[CoversClass(LodgingEvent::class)]
#[CoversClass(BedAssignment::class)]
final class StayTest extends TestCase
{
    public function testAStayKeepsWhatTheLodgingNeedsAndNothingElse(): void
    {
        $stay = new Stay('gn-2027', 'g7', $this->weekend(), [LodgingNeed::Quiet, LodgingNeed::NoUpperBunk], ['g2', 'g1'], ['r3', 'r1']);

        self::assertSame('gn-2027', $stay->event);
        self::assertSame('g7', $stay->guest);
        self::assertSame([LodgingNeed::NoUpperBunk, LodgingNeed::Quiet], $stay->needs);
        self::assertSame(['g2', 'g1'], $stay->roommates);
        self::assertSame(['r3', 'r1'], $stay->preferences);
        self::assertTrue($stay->asked('g1'));
        self::assertFalse($stay->asked('g3'));
        self::assertSame(1, $stay->rankOf('r3'));
        self::assertSame(2, $stay->rankOf('r1'));
        self::assertNull($stay->rankOf('r2'));
    }

    public function testTheLimitsOfAStayAreReachable(): void
    {
        $stay = new Stay(
            'e',
            'g',
            $this->weekend(),
            roommates: array_map(static fn (int $n): string => 'g'.$n, range(1, 10)),
            preferences: array_map(static fn (int $n): string => 'r'.$n, range(1, 20)),
        );

        self::assertCount(10, $stay->roommates);
        self::assertCount(20, $stay->preferences);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function wrongStays(): iterable
    {
        $weekend = StayDates::of('2027-06-11', '2027-06-13');

        yield 'a wrong event' => [static fn (): Stay => new Stay('', 'g1', $weekend), 'The event identifier is a letter or a digit'];
        yield 'an e-mail address as guest' => [static fn (): Stay => new Stay('e', 'g@example.org', $weekend), 'The guest identifier is a letter or a digit'];
        yield 'too many roommates' => [static fn (): Stay => new Stay('e', 'g', $weekend, roommates: array_map(static fn (int $n): string => 'g'.$n, range(1, 11))), 'A stay names at most 10 roommates.'];
        yield 'a roommate twice' => [static fn (): Stay => new Stay('e', 'g', $weekend, roommates: ['g1', 'g1']), 'A stay names one of its roommates twice.'];
        yield 'a wrong roommate' => [static fn (): Stay => new Stay('e', 'g', $weekend, roommates: ['g 1']), 'The guest identifier is a letter or a digit'];
        yield 'oneself' => [static fn (): Stay => new Stay('e', 'g', $weekend, roommates: ['g1', 'g']), 'A guest does not ask to room with themselves.'];
        yield 'too many rooms' => [static fn (): Stay => new Stay('e', 'g', $weekend, preferences: array_map(static fn (int $n): string => 'r'.$n, range(1, 21))), 'A stay names at most 20 preferred rooms.'];
        yield 'a room twice' => [static fn (): Stay => new Stay('e', 'g', $weekend, preferences: ['r1', 'r1']), 'A stay names one of its preferred rooms twice.'];
        yield 'a wrong room' => [static fn (): Stay => new Stay('e', 'g', $weekend, preferences: ['r/1']), 'The room identifier is a letter or a digit'];
        yield 'a wrong bed of an assignment' => [static fn (): BedAssignment => new BedAssignment('e', 'g', 'r1', '', $weekend), 'The bed identifier is a letter or a digit'];
        yield 'a wrong room of an assignment' => [static fn (): BedAssignment => new BedAssignment('e', 'g', '', 'b1', $weekend), 'The room identifier is a letter or a digit'];
        yield 'a wrong guest of an assignment' => [static fn (): BedAssignment => new BedAssignment('e', '', 'r1', 'b1', $weekend), 'The guest identifier is a letter or a digit'];
        yield 'a wrong event of an assignment' => [static fn (): BedAssignment => new BedAssignment('', 'g', 'r1', 'b1', $weekend), 'The event identifier is a letter or a digit'];
        yield 'a wrong event to open' => [static fn (): LodgingEvent => new LodgingEvent('e e', '2027-06-13'), 'The event identifier is a letter or a digit'];
        yield 'a wrong end' => [static fn (): LodgingEvent => new LodgingEvent('e', '2027-06-31'), 'A date is written YYYY-MM-DD and exists.'];
        yield 'negative roommates' => [static fn (): IntakePolicy => new IntakePolicy([], -1), 'A guest may name 0 to 10 roommates.'];
        yield 'too many roommates asked' => [static fn (): IntakePolicy => new IntakePolicy([], 11), 'A guest may name 0 to 10 roommates.'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('wrongStays')]
    public function testWrongStaysAreRefused(callable $build, string $message): void
    {
        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build();
    }

    public function testThePolicyAsksNothingSensitiveByDefault(): void
    {
        $policy = new IntakePolicy();

        self::assertSame([], $policy->needs);
        self::assertSame(3, $policy->roommates);
        $policy->check(new Stay('e', 'g', $this->weekend(), roommates: ['a', 'b', 'c']));

        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains('The lodging does not ask for "no_upper_bunk".');

        $policy->check(new Stay('e', 'g', $this->weekend(), [LodgingNeed::NoUpperBunk]));
    }

    public function testThePolicyRefusesTheFirstNeedItDoesNotAsk(): void
    {
        $policy = new IntakePolicy([LodgingNeed::Quiet, LodgingNeed::NoUpperBunk, LodgingNeed::Quiet]);

        self::assertSame([LodgingNeed::NoUpperBunk, LodgingNeed::Quiet], $policy->needs);
        $policy->check(new Stay('e', 'g', $this->weekend(), [LodgingNeed::Quiet, LodgingNeed::NoUpperBunk]));

        $this->expectExceptionMessageIsOrContains('The lodging does not ask for "ground_floor".');

        $policy->check(new Stay('e', 'g', $this->weekend(), [LodgingNeed::Quiet, LodgingNeed::GroundFloor, LodgingNeed::StepFree]));
    }

    public function testThePolicyLimitsTheRoommates(): void
    {
        $policy = new IntakePolicy([], 1);
        $policy->check(new Stay('e', 'g', $this->weekend(), roommates: ['a']));

        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains('A guest names at most 1 roommates.');

        $policy->check(new Stay('e', 'g', $this->weekend(), roommates: ['a', 'b']));
    }

    public function testThePolicyMayAskForNoRoommateAndTenAtMost(): void
    {
        self::assertSame(0, new IntakePolicy([], 0)->roommates);
        self::assertSame(10, new IntakePolicy([], 10)->roommates);
    }

    public function testAnEventIsDueForPurgingTheSetDaysAfterItsLastDay(): void
    {
        $event = new LodgingEvent('gn-2027', '2027-06-13');
        $utc = new DateTimeZone('UTC');

        self::assertSame('gn-2027', $event->id);
        self::assertSame('2027-06-13', $event->endDate());
        self::assertFalse($event->isDue(new DateTimeImmutable('2027-07-12 23:59', $utc), 30));
        self::assertTrue($event->isDue(new DateTimeImmutable('2027-07-13 00:00', $utc), 30));
        self::assertTrue($event->isDue(new DateTimeImmutable('2027-08-01', $utc), 30));
        self::assertFalse($event->isDue(new DateTimeImmutable('2027-06-12', $utc), 0));
        self::assertTrue($event->isDue(new DateTimeImmutable('2027-06-13 08:00', $utc), 0));
        // 21:00 in Toronto on July 12 is July 13 in UTC; the day of the clock's own zone counts.
        self::assertFalse($event->isDue(new DateTimeImmutable('2027-07-12 21:00', new DateTimeZone('America/Toronto')), 30));
    }

    public function testAnAssignmentIsABookingOfItsBed(): void
    {
        $assignment = new BedAssignment('gn', 'g7', 'r1', 'b2', $this->weekend());
        $booking = $assignment->booking();

        self::assertSame(['gn', 'g7', 'r1', 'b2'], [$assignment->event, $assignment->guest, $assignment->room, $assignment->bed]);
        self::assertTrue($assignment->isBed('r1', 'b2'));
        self::assertFalse($assignment->isBed('r1', 'b1'));
        self::assertFalse($assignment->isBed('r2', 'b2'));
        self::assertSame('g7', $booking->id);
        self::assertSame(1, $booking->quantity);
        self::assertSame(2 * 86_400, $booking->interval->seconds());
        self::assertSame('2027-06-11', $booking->interval->start->format('Y-m-d'));
    }

    private function weekend(): StayDates
    {
        return StayDates::of('2027-06-11', '2027-06-13');
    }
}
