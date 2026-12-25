<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Price::class)]
final class PriceTest extends TestCase
{
    use AssertsRefusal;

    public function testAnAmountIsAboveZeroAndBounded(): void
    {
        foreach ([1, Price::MAX_MINOR_UNITS] as $units) {
            $price = Price::amount(self::cents($units));
            self::assertSame([PriceKind::Amount, $units], [$price->kind, $price->amount?->minorUnits]);
        }

        foreach ([-1, 0, Price::MAX_MINOR_UNITS + 1] as $units) {
            self::assertProblem(AdProblem::InvalidPrice, static fn (): Price => Price::amount(self::cents($units)));
        }
    }

    public function testWhatIsFreeSwappedOrUnstatedHasNoAmount(): void
    {
        self::assertSame(
            [[PriceKind::Free, null], [PriceKind::Swap, null], [PriceKind::Unstated, null]],
            array_map(static fn (Price $price): array => [$price->kind, $price->amount], [Price::free(), Price::swap(), Price::unstated()]),
        );
    }

    private static function cents(int $units): Money
    {
        return Money::of($units, Currency::of('CAD'));
    }
}
