<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Domain;

use Phil\CommerceReturnsBundle\Domain\Rma\ItemCondition;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReturnLine::class)]
final class ReturnLineUnitsTest extends TestCase
{
    /**
     * @param list<array{int, int}> $taken
     * @param list<array{int, int}> $units
     */
    #[TestWith([4, 0, [], [[0, 4]]], 'none taken')]
    #[TestWith([2, 3, [], [[3, 2]]], 'the first ones, when no run is given')]
    #[TestWith([2, 3, [[0, 3]], [[3, 2]]], 'after a run')]
    #[TestWith([2, 3, [[2, 3]], [[0, 2]]], 'before a run')]
    #[TestWith([3, 3, [[2, 3]], [[0, 2], [5, 1]]], 'around a run')]
    #[TestWith([4, 3, [[5, 1], [3, 1], [1, 1]], [[0, 1], [2, 1], [4, 1], [6, 1]]], 'between runs in any order')]
    #[TestWith([2, 4, [[0, 3], [1, 1]], [[3, 2]]], 'runs that overlap')]
    #[TestWith([1, 2, [[1, 1], [1, 1]], [[0, 1]]], 'a unit taken twice')]
    public function testAReturnTakesTheFirstUnitsNoOtherHolds(int $quantity, int $before, array $taken, array $units): void
    {
        self::assertSame($units, ReturnLine::of('product:TEA', $quantity, ReturnReason::Other, 1_000, 10, $before, taken: $taken)->units);
    }

    /**
     * Twenty units at 5.00 less 0.50: one in two returned, cancelled and returned again.
     */
    public function testTheReturnsAddUpToTheLineWhateverWasCancelled(): void
    {
        $line = static fn (int $quantity, int $before, array $taken): ReturnLine => ReturnLine::of('product:DICE', $quantity, ReturnReason::Other, 9_950, 20, $before, taken: $taken);
        $lines = [];

        for ($i = 0; $i < 20; ++$i) {
            $lines[] = $line(1, $i, array_merge(...array_map(static fn (ReturnLine $held): array => $held->units, $lines)));
        }

        $kept = array_filter($lines, static fn (int $i): bool => 0 === $i % 2, \ARRAY_FILTER_USE_KEY);
        $rest = $line(10, 10, array_merge(...array_map(static fn (ReturnLine $held): array => $held->units, array_values($kept))));

        self::assertCount(10, $rest->units);
        self::assertSame(9_950, $rest->value() + array_sum(array_map(static fn (ReturnLine $held): int => $held->value(), $kept)));
        self::assertSame(101, $rest->shareOf(101) + array_sum(array_map(static fn (ReturnLine $held): int => $held->shareOf(101), $kept)));
    }

    public function testTheUnitsAreKept(): void
    {
        $line = ReturnLine::of('product:TEA', 3, ReturnReason::Other, 1_499, 6, 2, taken: [[1, 2]])->receivedAs(ItemCondition::Resellable);

        self::assertSame([[0, 1], [3, 2]], $line->units);
        self::assertEquals($line, ReturnLine::fromArray($line->toArray()));
    }

    /**
     * A line written before the units were numbered took those after the ones held then.
     */
    public function testALineWrittenBeforeKeepsWhatItWasWorth(): void
    {
        $data = ReturnLine::of('product:TEA', 1, ReturnReason::Other, 1_670, 3, 1)->toArray();
        unset($data['units']);
        $line = ReturnLine::fromArray($data);

        self::assertSame([[[1, 1]], 556, null], [$line->units, $line->value(), $line->condition]);
    }
}
