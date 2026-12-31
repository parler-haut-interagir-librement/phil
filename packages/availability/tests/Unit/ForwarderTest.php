<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use Override;
use Phil\Availability\Absence;
use Phil\Availability\AbsenceList;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\ForwardAnswer;
use Phil\Availability\Forwarder;
use Phil\Availability\Tests\Support\Time;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ForwardAnswer::class)]
#[CoversClass(Forwarder::class)]
final class ForwarderTest extends TestCase
{
    /**
     * Away the whole morning of March 2.
     */
    private function away(string $resource, ?string $forwardTo = null): Absence
    {
        return new Absence('away-'.$resource, $resource, Time::span('2027-03-02 08:00', '2027-03-02 12:00'), publicNote: 'Note of '.$resource, forwardTo: $forwardTo);
    }

    private function asked(): Interval
    {
        return Time::span('2027-03-02 10:00', '2027-03-02 11:00');
    }

    private function answer(string $resource, Absence ...$absences): ForwardAnswer
    {
        return new Forwarder(new AbsenceList(...$absences))->answer($resource, $this->asked());
    }

    public function testAResourceThatIsThereTakesItsBookings(): void
    {
        $answer = $this->answer('ana', $this->away('ben', 'ana'));

        self::assertSame('ana', $answer->takenBy);
        self::assertFalse($answer->isAbsent());
        self::assertFalse($answer->isForwarded());
        self::assertSame(['ana'], $answer->path);
        self::assertSame([], $answer->forVisitors());
    }

    public function testAnAbsenceWithoutForwardingLeadsToNobody(): void
    {
        $answer = $this->answer('ana', $this->away('ana'));

        self::assertNull($answer->takenBy);
        self::assertTrue($answer->isAbsent());
        self::assertFalse($answer->isForwarded());
    }

    public function testAnAbsenceForwardsToAnotherResource(): void
    {
        $answer = $this->answer('ana', $this->away('ana', 'ben'));

        self::assertSame('ana', $answer->resourceId);
        self::assertSame('ben', $answer->takenBy);
        self::assertTrue($answer->isAbsent());
        self::assertTrue($answer->isForwarded());
        self::assertSame(['ana', 'ben'], $answer->path);
    }

    public function testTheAbsenceOfTheNextResourceIsFollowedButNotShownToVisitors(): void
    {
        $answer = $this->answer('ana', $this->away('ana', 'ben'), $this->away('ben', 'chloe'));

        self::assertSame('chloe', $answer->takenBy);
        self::assertSame(['ana', 'ben', 'chloe'], $answer->path);
        self::assertCount(1, $answer->forVisitors());
        self::assertSame('Note of ana', $answer->forVisitors()[0]->note);
    }

    public function testAChainThatEndsOnAnAbsenceWithoutForwardingLeadsToNobody(): void
    {
        $answer = $this->answer('ana', $this->away('ana', 'ben'), $this->away('ben'));

        self::assertNull($answer->takenBy);
        self::assertSame(['ana', 'ben'], $answer->path);
    }

    public function testAChainThatComesBackLeadsToNobody(): void
    {
        $answer = $this->answer('ana', $this->away('ana', 'ben'), $this->away('ben', 'ana'));

        self::assertNull($answer->takenBy);
        self::assertSame(['ana', 'ben'], $answer->path);
    }

    #[DataProvider('chains')]
    public function testAChainIsFollowedTenTimes(int $forwards, ?string $takenBy): void
    {
        $absences = array_map(fn (int $step): Absence => $this->away('r'.$step, 'r'.($step + 1)), range(0, $forwards - 1));
        $answer = $this->answer('r0', ...$absences);

        self::assertSame($takenBy, $answer->takenBy);
        self::assertCount(11, $answer->path);
    }

    /**
     * @return iterable<string, array{int, ?string}>
     */
    public static function chains(): iterable
    {
        yield 'ten' => [10, 'r10'];
        yield 'eleven' => [11, null];
    }

    public function testTheFirstAbsenceThatForwardsIsFollowed(): void
    {
        $silent = new Absence('a-1', 'ana', Time::span('2027-03-02 09:00', '2027-03-02 10:15'));
        $second = new Absence('a-2', 'ana', Time::span('2027-03-02 10:15', '2027-03-02 10:30'), forwardTo: 'ben');
        $third = new Absence('a-3', 'ana', Time::span('2027-03-02 10:30', '2027-03-02 10:45'), forwardTo: 'chloe');
        $answer = $this->answer('ana', $third, $second, $silent);

        self::assertSame('ben', $answer->takenBy);
        self::assertSame([$silent, $second, $third], $answer->absences);
    }

    public function testAnAbsenceThatOnlyTouchesTheSpanForwardsNothing(): void
    {
        $before = new Absence('a-1', 'ana', Time::span('2027-03-02 09:00', '2027-03-02 10:00'), forwardTo: 'ben');
        $after = new Absence('a-2', 'ana', Time::span('2027-03-02 11:00', '2027-03-02 12:00'), forwardTo: 'ben');

        self::assertSame('ana', $this->answer('ana', $before, $after)->takenBy);
    }

    public function testIdentifiersThatAreTheSameNumberAreNotTheSameResource(): void
    {
        $answer = $this->answer('1', $this->away('1', '01'));

        self::assertSame('01', $answer->takenBy);
        self::assertSame(['1', '01'], $answer->path);
    }

    public function testABookThatGivesTooMuchIsSorted(): void
    {
        $book = new readonly class([$this->away('ben', 'zoe'), new Absence('late', 'ana', Time::span('2027-03-02 10:30', '2027-03-02 12:00'), forwardTo: 'chloe'), new Absence('yesterday', 'ana', Time::span('2027-03-01 10:00', '2027-03-01 11:00'), forwardTo: 'zoe'), new Absence('early', 'ana', Time::span('2027-03-02 09:00', '2027-03-02 10:30'), forwardTo: 'dan')]) implements AbsenceBook {
            /**
             * @param list<Absence> $absences
             */
            public function __construct(
                private array $absences,
            ) {
            }

            #[Override]
            public function during(string $resourceId, Interval $interval): array
            {
                return $this->absences;
            }
        };
        $answer = new Forwarder($book)->answer('ana', $this->asked());

        self::assertSame(['early', 'late'], array_map(static fn (Absence $absence): string => $absence->id, $answer->absences));
        self::assertSame('dan', $answer->takenBy);
    }
}
