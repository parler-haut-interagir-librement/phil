<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Domain\Policy\MileageRate;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MileageRate::class)]
final class MileageRateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function rates(): iterable
    {
        yield 'cents' => ['0.70', 'CAD', 7000];
        yield 'a tenth of a cent' => ['0.705', 'CAD', 7050];
        yield 'a hundredth of a cent' => ['0.7055', 'CAD', 7055];
        yield 'the least' => ['0.0001', 'CAD', 1];
        yield 'the most' => ['100', 'CAD', 1_000_000];
        yield 'whole' => ['1', 'CAD', 10_000];
        yield 'a currency without cents' => ['30.25', 'JPY', 3025];
    }

    #[DataProvider('rates')]
    public function testARateIsReadInHundredthsOfTheMinorUnit(string $rate, string $currency, int $hundredths): void
    {
        $read = MileageRate::ofDecimal($rate, Currency::of($currency), 'km');

        self::assertSame($hundredths, $read->hundredthsOfMinor);
        self::assertSame($currency, $read->currency->code);
        self::assertSame('km', $read->unit);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notRates(): iterable
    {
        yield 'too fine' => ['0.70551', 'The expense policy is invalid: the mileage rate is a decimal of at most 4 places.'];
        yield 'four digits' => ['1000', 'The expense policy is invalid: the mileage rate is a decimal of at most 4 places.'];
        yield 'a word' => ['free', 'The expense policy is invalid: the mileage rate is a decimal of at most 4 places.'];
        yield 'negative' => ['-0.5', 'The expense policy is invalid: the mileage rate is a decimal of at most 4 places.'];
        yield 'nothing' => ['0', 'The expense policy is invalid: the mileage rate is above zero and at most 100 units of the currency.'];
        yield 'above a hundred' => ['100.0001', 'The expense policy is invalid: the mileage rate is above zero and at most 100 units of the currency.'];
    }

    #[DataProvider('notRates')]
    public function testWhatIsNotARateIsRefused(string $rate, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains($message);

        MileageRate::ofDecimal($rate, Currency::of('CAD'), 'km');
    }

    public function testTheUnitIsKilometresOrMiles(): void
    {
        self::assertSame('mi', MileageRate::of(1, Currency::of('USD'), 'mi')->unit);

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('the mileage unit is "km" or "mi"');

        MileageRate::of(1, Currency::of('USD'), 'm');
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'exact' => ['0.70', '12.5', 875];
        yield 'half a cent rounds up' => ['0.75', '0.1', 8];
        yield 'below half a cent rounds down' => ['0.7499', '0.1', 7];
        yield 'the farthest at the most' => ['100', '99999.9', 999_999_000];
    }

    #[DataProvider('amounts')]
    public function testTheAmountOfADistanceIsRoundedHalfUp(string $rate, string $distance, int $cents): void
    {
        $amount = MileageRate::ofDecimal($rate, Currency::of('CAD'), 'km')->amountFor(Distance::read($distance));

        self::assertSame($cents, $amount->minorUnits);
        self::assertSame('CAD', $amount->currency->code);
    }
}
