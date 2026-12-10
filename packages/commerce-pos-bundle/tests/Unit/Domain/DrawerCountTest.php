<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Domain;

use Phil\CommercePosBundle\Domain\ValueObject\DrawerCount;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawerCount::class)]
final class DrawerCountTest extends TestCase
{
    public function testTheNotesAndCoinsAddUpToTheCashCounted(): void
    {
        $count = DrawerCount::of(Currency::of('CAD'), [5 => 3, 2_000 => 2, 100 => 0, 200 => 7]);

        self::assertSame([2_000 => 2, 200 => 7, 5 => 3], $count->pieces);
        self::assertSame(['CAD', 5_415], [$count->total()->currency->code, $count->total()->minorUnits]);
    }

    public function testAnEmptyDrawerCountsZero(): void
    {
        self::assertSame([[], 0], [DrawerCount::of(Currency::of('CAD'), [])->pieces, DrawerCount::of(Currency::of('CAD'), [])->total()->minorUnits]);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function badCounts(): iterable
    {
        $pieces = 'A drawer count gives, for denominations of 1 to 1000000 minor units, 0 to 100000 pieces each.';

        yield 'too many denominations' => [array_fill(1, 33, 1), 'A drawer is counted in 32 denominations at most.'];
        yield 'denomination zero' => [[0 => 1], $pieces];
        yield 'denomination too large' => [[1_000_001 => 1], $pieces];
        yield 'denomination not a number' => [['twenty' => 1], $pieces];
        yield 'negative pieces' => [[500 => -1], $pieces];
        yield 'too many pieces' => [[500 => 100_001], $pieces];
        yield 'pieces not a number' => [[500 => '2'], $pieces];
    }

    /**
     * @param array<array-key, mixed> $pieces
     */
    #[DataProvider('badCounts')]
    public function testACountIsChecked(array $pieces, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        DrawerCount::of(Currency::of('CAD'), $pieces);
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame(1_000_000 * 100_000, DrawerCount::of(Currency::of('CAD'), [1_000_000 => 100_000])->total()->minorUnits);
        self::assertCount(32, DrawerCount::of(Currency::of('CAD'), array_fill(1, 32, 1))->pieces);
    }
}
