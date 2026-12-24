<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Application\ConfiguredTerms;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredTerms::class)]
final class ConfiguredTermsTest extends TestCase
{
    use AssertsRefusal;

    public function testTheTermsAreReadByName(): void
    {
        $terms = new ConfiguredTerms([
            'three_months' => self::config(['grace_days' => 10]),
            'twelve_weeks' => self::config(['instalments' => 6, 'interval' => 'P2W', 'minimum' => '300.00']),
        ])->get('three_months');

        self::assertSame('three_months', $terms->name);
        self::assertSame(3, $terms->instalments);
        self::assertSame('P1M', $terms->interval);
        self::assertSame(15_000, $terms->minimum->minorUnits);
        self::assertSame('CAD', $terms->minimum->currency->code);
        self::assertNull($terms->deadline);
        self::assertSame(10, $terms->graceDays);
    }

    public function testAnUnknownNameIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredTerms(['three' => self::config()])->get('four'), 'No payment plan terms are named "four".');
    }

    public function testTheTermsOfferedForATotalKeepTheOrderOfTheConfiguration(): void
    {
        $terms = new ConfiguredTerms([
            'small' => self::config(['minimum' => '50.00']),
            'large' => self::config(['minimum' => '500.00']),
            'usd' => self::config(['currency' => 'USD', 'minimum' => '1.00']),
            'any' => self::config(['minimum' => '0']),
        ]);
        $at = new DateTimeImmutable('2026-12-01');

        self::assertSame(['small', 'any'], $this->names($terms->offeredFor(Money::of(10_000, Currency::of('CAD')), $at)));
        self::assertSame(['small', 'large', 'any'], $this->names($terms->offeredFor(Money::of(50_000, Currency::of('CAD')), $at)));
        self::assertSame([], new ConfiguredTerms([])->offeredFor(Money::of(50_000, Currency::of('CAD')), $at));
    }

    public function testANumericNameIsReadAsText(): void
    {
        self::assertSame('12', new ConfiguredTerms([12 => self::config()])->get('12')->name);
    }

    public function testADateAloneIsTheEndOfThatDay(): void
    {
        $terms = new ConfiguredTerms(['t' => self::config(['deadline' => '2027-03-01'])])->get('t');

        self::assertEquals(new DateTimeImmutable('2027-03-01 23:59:59'), $terms->deadline);
    }

    public function testAMomentIsKeptAsItIs(): void
    {
        $terms = new ConfiguredTerms(['t' => self::config(['deadline' => '2027-03-01 12:00:00'])])->get('t');

        self::assertEquals(new DateTimeImmutable('2027-03-01 12:00:00'), $terms->deadline);
    }

    public function testADeadlineThatIsNotADateIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredTerms(['t' => self::config(['deadline' => 'soon'])]), 'The deadline of the terms "t" is not a date: "soon".');
    }

    public function testAMinimumThatIsNotAnAmountIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredTerms(['t' => self::config(['minimum' => '1.005'])]), 'The minimum of the terms "t" is not an amount: ');
    }

    public function testAnUnknownCurrencyIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredTerms(['t' => self::config(['currency' => 'XYZ'])]), 'The minimum of the terms "t" is not an amount: ');
    }

    public function testTermsTheDomainRefusesAreRefused(): void
    {
        self::assertRefused(static fn (): mixed => new ConfiguredTerms(['t' => self::config(['interval' => 'P1H'])]), 'is not an interval');
    }

    /**
     * @param array{instalments?: int, interval?: string, currency?: string, minimum?: string, deadline?: ?string, grace_days?: int} $overrides
     *
     * @return array{instalments: int, interval: string, currency: string, minimum: string, deadline: ?string, grace_days: int}
     */
    private static function config(array $overrides = []): array
    {
        return $overrides + ['instalments' => 3, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '150.00', 'deadline' => null, 'grace_days' => 7];
    }

    /**
     * @param list<PlanTerms> $terms
     *
     * @return list<string>
     */
    private function names(array $terms): array
    {
        return array_map(static fn (PlanTerms $term): string => $term->name, $terms);
    }
}
