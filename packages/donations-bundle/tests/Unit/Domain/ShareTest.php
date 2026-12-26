<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Phil\DonationsBundle\Domain\Fund\Share;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Share::class)]
final class ShareTest extends TestCase
{
    use AssertsRefusal;

    #[DataProvider('shares')]
    public function testAShare(int $amount, int $part, int $whole, int $expected): void
    {
        $share = Share::of(Money::of($amount, Currency::of('JPY')), $part, $whole);

        self::assertSame([$expected, 'JPY'], [$share->minorUnits, $share->currency->code]);
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function shares(): iterable
    {
        yield 'nothing' => [2_500, 0, 100, 0];
        yield 'the whole' => [2_500, 100, 100, 2_500];
        yield 'the whole, of one unit' => [2_500, 1, 1, 2_500];
        yield 'a half is rounded up' => [25, 1, 2, 13];
        yield 'below a half is rounded down' => [10, 1, 3, 3];
        yield 'above a half is rounded up' => [10, 2, 3, 7];
        yield 'one unit of two' => [1, 1, 2, 1];
        yield 'less than a half of a unit' => [1, 1, 3, 0];
        yield 'an odd whole' => [3, 1, 7, 0];
        yield 'of the largest whole' => [2 ** 61, 2 ** 61 - 1, 2 ** 61, 2 ** 61 - 1];
        yield 'a half of the largest amount' => [\PHP_INT_MAX, 1, 2, 4_611_686_018_427_387_904];
        yield 'two large numbers' => [900_000_000_000_000_001, 700_000_000_000_000_000, 900_000_000_000_000_000, 700_000_000_000_000_001];
    }

    #[DataProvider('refused')]
    public function testRefused(int $amount, int $part, int $whole): void
    {
        self::assertRefused(static fn (): Money => Share::of(Money::of($amount, Currency::of('CAD')), $part, $whole), \sprintf('The share %d of %d of an amount cannot be taken.', $part, $whole));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function refused(): iterable
    {
        yield 'a negative amount' => [-1, 1, 2];
        yield 'a negative part' => [1, -1, 2];
        yield 'above the whole' => [2_500, 101, 100];
        yield 'of nothing' => [1, 0, 0];
        yield 'of too large a whole' => [1, 1, 2 ** 61 + 1];
    }
}
