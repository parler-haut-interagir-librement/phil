<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Domain;

use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\Term;
use Phil\MembershipBundle\Domain\Level\TermKind;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Term::class)]
#[CoversClass(MembershipRefused::class)]
final class TermTest extends TestCase
{
    /**
     * @return iterable<string, array{Term, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'a year from joining' => [Term::anniversary(12), '2026-06-10 14:30', '2027-06-10 14:30'];
        yield 'a month from the 31st, without spilling into March' => [Term::anniversary(1), '2027-01-31 09:00', '2027-02-28 09:00'];
        yield 'a month from the 31st of a leap year' => [Term::anniversary(1), '2028-01-31 09:00', '2028-02-29 09:00'];
        yield 'over a year end' => [Term::anniversary(3), '2026-11-15 00:00', '2027-02-15 00:00'];
        yield 'ten years' => [Term::anniversary(120), '2026-01-01 00:00', '2036-01-01 00:00'];
        yield 'the calendar year' => [Term::fixed(12), '2026-06-10 14:30', '2027-01-01 00:00'];
        yield 'the calendar year, joined on its first instant' => [Term::fixed(12), '2026-01-01 00:00', '2027-01-01 00:00'];
        yield 'the calendar year, joined on its last day' => [Term::fixed(12), '2026-12-31 23:59', '2027-01-01 00:00'];
        yield 'a year from September, joined before it' => [Term::fixed(12, 9), '2026-06-10 14:30', '2026-09-01 00:00'];
        yield 'a year from September, joined after it' => [Term::fixed(12, 9), '2026-10-10 14:30', '2027-09-01 00:00'];
        yield 'a year from the 15th of September' => [Term::fixed(12, 9, 15), '2026-09-14 23:00', '2026-09-15 00:00'];
        yield 'quarters' => [Term::fixed(3), '2026-05-20 12:00', '2026-07-01 00:00'];
        yield 'months' => [Term::fixed(1), '2026-05-20 12:00', '2026-06-01 00:00'];
        yield 'half years from April' => [Term::fixed(6, 4), '2026-02-01 00:00', '2026-04-01 00:00'];
    }

    #[DataProvider('periods')]
    public function testAPeriodEnds(Term $term, string $start, string $end): void
    {
        self::assertEquals(Levels::at($end), $term->endOf(Levels::at($start)));
    }

    public function testAPeriodEndsInTheTimeZoneOfItsStart(): void
    {
        $end = Term::fixed(12)->endOf(Levels::at('2026-06-10 14:30'));

        self::assertSame('2027-01-01T00:00:00-05:00', $end?->format(\DATE_ATOM));
    }

    public function testALifetimeNeverEnds(): void
    {
        self::assertNull(Term::lifetime()->endOf(Levels::at('2026-06-10')));
        self::assertSame(TermKind::Lifetime, Term::lifetime()->kind);
    }

    public function testTheTermKeepsWhatItWasGiven(): void
    {
        $term = Term::fixed(6, 9, 15);

        self::assertSame([TermKind::Fixed, 6, 9, 15], [$term->kind, $term->months, $term->anchorMonth, $term->anchorDay]);
        self::assertSame([TermKind::Anniversary, 1, 1, 1], [Term::anniversary(1)->kind, Term::anniversary(1)->months, Term::anniversary(1)->anchorMonth, Term::anniversary(1)->anchorDay]);
        self::assertSame([0, 1, 1], [Term::lifetime()->months, Term::lifetime()->anchorMonth, Term::lifetime()->anchorDay]);
    }

    /**
     * @return iterable<string, array{callable(): Term, string}>
     */
    public static function invalid(): iterable
    {
        yield 'no month' => [static fn (): Term => Term::anniversary(0), 'a period lasts 1 to 120 months'];
        yield 'more than ten years' => [static fn (): Term => Term::anniversary(121), 'a period lasts 1 to 120 months'];
        yield 'five months on a calendar' => [static fn (): Term => Term::fixed(5), 'a fixed period lasts 1, 2, 3, 4, 6 or 12 months'];
        yield 'month zero' => [static fn (): Term => Term::fixed(12, 0), 'the anchor of fixed periods is a month and a day from 1 to 28'];
        yield 'month thirteen' => [static fn (): Term => Term::fixed(12, 13), 'the anchor of fixed periods is a month and a day from 1 to 28'];
        yield 'day zero' => [static fn (): Term => Term::fixed(12, 1, 0), 'the anchor of fixed periods is a month and a day from 1 to 28'];
        yield 'a day some months lack' => [static fn (): Term => Term::fixed(12, 1, 29), 'the anchor of fixed periods is a month and a day from 1 to 28'];
    }

    /**
     * @param callable(): Term $term
     */
    #[DataProvider('invalid')]
    public function testAnInvalidTermIsRefused(callable $term, string $why): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('The term of a membership is invalid: '.$why.'.');

        $term();
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame(12, Term::fixed(12, 12, 28)->anchorMonth);
        self::assertSame(1, Term::fixed(12, 1, 1)->anchorDay);
    }
}
