<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanTerms::class)]
#[CoversClass(Instalment::class)]
#[CoversClass(PaymentPlanRefused::class)]
final class PlanTermsTest extends TestCase
{
    use AssertsRefusal;

    public function testTheTermsKeepWhatTheyAreGiven(): void
    {
        $deadline = new DateTimeImmutable('2027-06-30 23:59:59');
        $terms = new PlanTerms('three_months', 3, 'P2W', self::cad(15_000), $deadline, 10);

        self::assertSame('three_months', $terms->name);
        self::assertSame(3, $terms->instalments);
        self::assertSame('P2W', $terms->interval);
        self::assertSame(2, $terms->every);
        self::assertSame('W', $terms->unit);
        self::assertSame(15_000, $terms->minimum->minorUnits);
        self::assertSame($deadline, $terms->deadline);
        self::assertSame(10, $terms->graceDays);
        self::assertSame(7, new PlanTerms('t', 2, 'P1M', self::cad(0))->graceDays);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Three'];
        yield 'leading dash' => ['-three'];
        yield 'space' => ['three months'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'trailing line' => ["three\n"];
    }

    #[DataProvider('badNames')]
    public function testANameIsLowercaseLettersDigitsAndDashes(string $name): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms($name, 3, 'P1M', self::cad(0)), 'is not the name of payment plan terms');
    }

    public function testTheLongestNameIsAccepted(): void
    {
        self::assertSame(64, \strlen(new PlanTerms(str_repeat('a', 64), 3, 'P1M', self::cad(0))->name));
        self::assertSame('9_a-b', new PlanTerms('9_a-b', 3, 'P1M', self::cad(0))->name);
    }

    public function testARefusalQuotesTheStartOfAName(): void
    {
        try {
            new PlanTerms('Z'.str_repeat('é', 100), 3, 'P1M', self::cad(0));
            self::fail('A name of accents is refused.');
        } catch (PaymentPlanRefused $paymentPlanRefused) {
            self::assertStringContainsString('"Z'.str_repeat('é', 79).'"', $paymentPlanRefused->getMessage());
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badCounts(): iterable
    {
        yield 'one' => [1];
        yield 'twenty-five' => [25];
    }

    #[DataProvider('badCounts')]
    public function testAPlanHasTwoToTwentyFourInstalments(int $count): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms('t', $count, 'P1D', self::cad(0)), \sprintf('A plan has 2 to 24 instalments, not %d.', $count));
    }

    public function testTheBoundsOfTheCountAreAccepted(): void
    {
        self::assertSame(2, new PlanTerms('t', 2, 'P1M', self::cad(0))->instalments);
        self::assertSame(24, new PlanTerms('t', 24, 'P1D', self::cad(0))->instalments);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIntervals(): iterable
    {
        yield 'zero' => ['P0M'];
        yield 'hours' => ['PT1H'];
        yield 'two units' => ['P1M2D'];
        yield 'five digits' => ['P10000D'];
        yield 'leading zero' => ['P01M'];
        yield 'no period' => ['1M'];
        yield 'trailing' => ["P1M\n"];
        yield 'leading' => [' P1M'];
    }

    #[DataProvider('badIntervals')]
    public function testAnIntervalIsOneUnitOfDaysWeeksMonthsOrYears(string $interval): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms('t', 3, $interval, self::cad(0)), 'is not an interval of days, weeks, months or years');
    }

    public function testAPlanSpansTenYearsAtMost(): void
    {
        self::assertSame(365, new PlanTerms('t', 11, 'P365D', self::cad(0))->every);
        self::assertSame(1, new PlanTerms('t', 10, 'P1Y', self::cad(0))->every);

        self::assertRefused(static fn (): mixed => new PlanTerms('t', 11, 'P366D', self::cad(0)), 'The instalments of "t" span more than 3650 days.');
    }

    public function testAYearlyPlanIsCountedAtItsLongestYear(): void
    {
        $this->expectException(PaymentPlanRefused::class);

        new PlanTerms('t', 11, 'P53W', self::cad(0));
    }

    public function testAMonthlyPlanIsCountedAtItsLongestMonth(): void
    {
        self::assertSame('M', new PlanTerms('t', 2, 'P117M', self::cad(0))->unit);

        $this->expectException(PaymentPlanRefused::class);

        new PlanTerms('t', 2, 'P118M', self::cad(0));
    }

    public function testTheMinimumIsNotNegative(): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms('t', 3, 'P1M', self::cad(-1)), 'The minimum of "t" is not a negative amount.');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badGraces(): iterable
    {
        yield 'negative' => [-1];
        yield 'over sixty' => [61];
    }

    #[DataProvider('badGraces')]
    public function testADeclinedInstalmentIsFixedWithinSixtyDays(int $days): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms('t', 3, 'P1M', self::cad(0), null, $days), \sprintf('A declined instalment is fixed within 0 to 60 days, not %d.', $days));
    }

    public function testTheBoundsOfTheCorrectionPeriodAreAccepted(): void
    {
        self::assertSame(0, new PlanTerms('t', 3, 'P1M', self::cad(0), null, 0)->graceDays);
        self::assertSame(60, new PlanTerms('t', 3, 'P1M', self::cad(0), null, 60)->graceDays);
    }

    public function testWithoutDeadlineEveryInstalmentIsOffered(): void
    {
        self::assertSame(4, new PlanTerms('t', 4, 'P1M', self::cad(0))->instalmentsAt(new DateTimeImmutable('2026-12-01')));
    }

    public function testTheDeadlineCapsTheInstalments(): void
    {
        $terms = new PlanTerms('t', 6, 'P1M', self::cad(0), new DateTimeImmutable('2027-03-01 10:00:00'));

        self::assertSame(4, $terms->instalmentsAt(new DateTimeImmutable('2026-12-01 10:00:00')), 'An instalment on the deadline itself counts.');
        self::assertSame(3, $terms->instalmentsAt(new DateTimeImmutable('2026-12-01 10:00:01')));
        self::assertSame(1, $terms->instalmentsAt(new DateTimeImmutable('2027-02-15')));
        self::assertSame(0, $terms->instalmentsAt(new DateTimeImmutable('2027-03-02')));
    }

    public function testAnOrderIsOfferedThePlanFromTheMinimumInItsCurrency(): void
    {
        $terms = new PlanTerms('t', 3, 'P1M', self::cad(15_000));
        $at = new DateTimeImmutable('2026-12-01');

        self::assertTrue($terms->offers(self::cad(15_000), $at));
        self::assertTrue($terms->offers(self::cad(15_001), $at));
        self::assertFalse($terms->offers(self::cad(14_999), $at));
        self::assertFalse($terms->offers(Money::of(20_000, Currency::of('USD')), $at));
    }

    public function testAnOrderWithNothingToPayIsNotOffered(): void
    {
        $terms = new PlanTerms('t', 3, 'P1M', self::cad(0));

        self::assertFalse($terms->offers(self::cad(0), new DateTimeImmutable('2026-12-01')));
        self::assertTrue($terms->offers(self::cad(10_000), new DateTimeImmutable('2026-12-01')));
    }

    public function testEveryInstalmentHoldsAtLeastOneCent(): void
    {
        $at = new DateTimeImmutable('2026-12-01');
        $terms = new PlanTerms('t', 3, 'P1M', self::cad(0));

        self::assertFalse($terms->offers(self::cad(2), $at));
        self::assertTrue($terms->offers(self::cad(3), $at));
        self::assertTrue(new PlanTerms('t', 3, 'P1M', self::cad(0), new DateTimeImmutable('2027-01-01'))->offers(self::cad(2), $at), 'The deadline leaves two instalments.');
    }

    public function testAPlanNeedsTwoInstalmentsBeforeTheDeadline(): void
    {
        $terms = new PlanTerms('t', 3, 'P1M', self::cad(0), new DateTimeImmutable('2027-01-01 10:00:00'));

        self::assertTrue($terms->offers(self::cad(10_000), new DateTimeImmutable('2026-12-01 10:00:00')));
        self::assertFalse($terms->offers(self::cad(10_000), new DateTimeImmutable('2026-12-01 10:00:01')));
    }

    public function testTheLeftOverCentsGoToTheFirstInstalments(): void
    {
        $schedule = new PlanTerms('t', 3, 'P1M', self::cad(0))->schedule(self::cad(10_000), new DateTimeImmutable('2026-12-01 10:00:00'));

        self::assertSame([3_334, 3_333, 3_333], $this->amounts($schedule));
        self::assertSame([1, 2, 3], array_map(static fn (Instalment $instalment): int => $instalment->position, $schedule));

        $four = new PlanTerms('t', 4, 'P1M', self::cad(0))->schedule(self::cad(10_002), new DateTimeImmutable('2026-12-01'));

        self::assertSame([2_501, 2_501, 2_500, 2_500], $this->amounts($four));
    }

    public function testTheSameTotalAlwaysGivesTheSameSchedule(): void
    {
        $terms = new PlanTerms('t', 3, 'P1M', self::cad(0));
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        self::assertEquals($terms->schedule(self::cad(10_000), $at), $terms->schedule(self::cad(10_000), $at));
    }

    public function testAMonthFromTheThirtyFirstFallsOnTheLastDayOfAShorterMonth(): void
    {
        $schedule = new PlanTerms('t', 4, 'P1M', self::cad(0))->schedule(self::cad(10_000), new DateTimeImmutable('2027-01-31 15:30:00'));

        self::assertSame(['2027-01-31 15:30', '2027-02-28 15:30', '2027-03-31 15:30', '2027-04-30 15:30'], $this->dates($schedule));
    }

    public function testEveryTwoMonths(): void
    {
        $schedule = new PlanTerms('t', 3, 'P2M', self::cad(0))->schedule(self::cad(10_000), new DateTimeImmutable('2026-12-31 09:00:00'));

        self::assertSame(['2026-12-31 09:00', '2027-02-28 09:00', '2027-04-30 09:00'], $this->dates($schedule));
    }

    public function testAYearFromTheTwentyNinthOfFebruary(): void
    {
        $schedule = new PlanTerms('t', 2, 'P1Y', self::cad(0))->schedule(self::cad(10_000), new DateTimeImmutable('2028-02-29 12:00:00'));

        self::assertSame(['2028-02-29 12:00', '2029-02-28 12:00'], $this->dates($schedule));
    }

    public function testWeeksAndDays(): void
    {
        $at = new DateTimeImmutable('2026-12-28 08:00:00');

        self::assertSame(['2026-12-28 08:00', '2027-01-11 08:00', '2027-01-25 08:00'], $this->dates(new PlanTerms('t', 3, 'P2W', self::cad(0))->schedule(self::cad(900), $at)));
        self::assertSame(['2026-12-28 08:00', '2027-01-07 08:00'], $this->dates(new PlanTerms('t', 2, 'P10D', self::cad(0))->schedule(self::cad(900), $at)));
    }

    public function testAScheduleTheTermsDoNotOfferIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new PlanTerms('t', 3, 'P1M', self::cad(10_000))->schedule(self::cad(9_999), new DateTimeImmutable('2026-12-01')), 'The terms "t" do not offer a plan for 99.99 CAD on 2026-12-01.');
    }

    private static function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }

    /**
     * @param list<Instalment> $schedule
     *
     * @return list<int>
     */
    private function amounts(array $schedule): array
    {
        return array_map(static fn (Instalment $instalment): int => $instalment->amount->minorUnits, $schedule);
    }

    /**
     * @param list<Instalment> $schedule
     *
     * @return list<string>
     */
    private function dates(array $schedule): array
    {
        return array_map(static fn (Instalment $instalment): string => $instalment->dueAt->format('Y-m-d H:i'), $schedule);
    }
}
