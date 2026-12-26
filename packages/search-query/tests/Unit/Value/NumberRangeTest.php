<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit\Value;

use Closure;
use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Value\NumberRange;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class NumberRangeTest extends TestCase
{
    #[DataProvider('ranges')]
    public function testWhatARangeHolds(NumberRange $range, string $written, bool $below, bool $first, bool $inside, bool $last, bool $above): void
    {
        self::assertSame($written, $range->write());
        self::assertSame([$below, $first, $inside, $last, $above], array_map($range->contains(...), [1.9, 2, 2.5, 3.0, 3.1]));
    }

    /**
     * @return iterable<array{NumberRange, string, bool, bool, bool, bool, bool}>
     */
    public static function ranges(): iterable
    {
        yield [NumberRange::exactly(2), '2', false, true, false, false, false];
        yield [NumberRange::between(2, 3), '2..3', false, true, true, true, false];
        yield [NumberRange::between(2.0, 2), '2', false, true, false, false, false];
        yield [NumberRange::atLeast(2), '>=2', false, true, true, true, true];
        yield [NumberRange::moreThan(2), '>2', false, false, true, true, true];
        yield [NumberRange::atMost(3), '<=3', true, true, true, true, false];
        yield [NumberRange::lessThan(3), '<3', true, true, true, false, false];
    }

    #[DataProvider('numbers')]
    public function testANumberIsWrittenWithoutAnExponent(int|float $number, string $written): void
    {
        $precision = \ini_get('precision');

        try {
            ini_set('precision', '3');

            self::assertSame($written, NumberRange::exactly($number)->write());
        } finally {
            ini_set('precision', $precision);
        }
    }

    /**
     * @return iterable<array{int|float, string}>
     */
    public static function numbers(): iterable
    {
        yield [0, '0'];
        yield [-0.0, '0'];
        yield [100.0, '100'];
        yield [0.000001, '0.000001'];
        yield [0.12345, '0.12345'];
        yield [-0.1, '-0.1'];
        yield [123456789012345.1, '123456789012345.1'];
        yield [9007199254.740993, '9007199254.740993'];
        yield [999_999_999_999_999, '999999999999999'];
        yield [-999_999_999_999_999, '-999999999999999'];
        yield [999_999_999_999_999.5, '999999999999999.5'];
    }

    /**
     * @param Closure(): NumberRange $build
     */
    #[DataProvider('wrongNumbers')]
    public function testANumberNobodyCouldTypeIsRefused(Closure $build): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains('A number has at most 15 digits before the point and 6 after it.');

        $build();
    }

    /**
     * @return iterable<array{Closure(): NumberRange}>
     */
    public static function wrongNumbers(): iterable
    {
        foreach ([\NAN, \INF, -\INF, \PHP_INT_MIN, 1_000_000_000_000_000, -1_000_000_000_000_000, 0.0000001, 1e300] as $number) {
            yield [static fn (): NumberRange => NumberRange::atLeast($number)];
            yield [static fn (): NumberRange => NumberRange::atMost($number)];
        }
    }

    public function testARangeEndsAfterItStarts(): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains('A range of numbers ends after it starts.');

        NumberRange::between(2, 1.5);
    }
}
