<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Distance::class)]
final class DistanceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function distances(): iterable
    {
        yield 'a tenth' => ['0.1', 1, '0.1'];
        yield 'whole' => ['12', 120, '12.0'];
        yield 'with a decimal' => ['12.5', 125, '12.5'];
        yield 'leading zeros' => ['007.3', 73, '7.3'];
        yield 'the farthest' => ['99999.9', 999_999, '99999.9'];
    }

    #[DataProvider('distances')]
    public function testADistanceIsReadInTenths(string $typed, int $tenths, string $decimal): void
    {
        $distance = Distance::read($typed);

        self::assertSame($tenths, $distance->tenths);
        self::assertSame($decimal, $distance->toDecimal());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDistances(): iterable
    {
        yield 'empty' => [''];
        yield 'nothing' => ['0'];
        yield 'nothing with a decimal' => ['0.0'];
        yield 'too far' => ['100000'];
        yield 'two decimals' => ['1.25'];
        yield 'a point without a decimal' => ['1.'];
        yield 'a decimal without a unit' => ['.5'];
        yield 'negative' => ['-1'];
        yield 'an exponent' => ['1e3'];
        yield 'a comma' => ['1,5'];
        yield 'a space before' => [' 1'];
        yield 'a line after' => ["1\n"];
    }

    #[DataProvider('notDistances')]
    public function testWhatIsNotADistanceIsRefused(string $typed): void
    {
        $this->expectException(ExpenseRefused::class);

        Distance::read($typed);
    }

    public function testTheTenthsAreBounded(): void
    {
        self::assertSame(1, Distance::ofTenths(1)->tenths);
        self::assertSame(Distance::MAXIMUM_TENTHS, Distance::ofTenths(999_999)->tenths);

        foreach ([0, -1, 1_000_000] as $tenths) {
            try {
                Distance::ofTenths($tenths);
                self::fail(\sprintf('%d tenths are refused.', $tenths));
            } catch (ExpenseRefused $refused) {
                self::assertSame('The distance is invalid: it is 0.1 to 99999.9.', $refused->getMessage());
            }
        }
    }
}
