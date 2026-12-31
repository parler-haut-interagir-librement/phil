<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Internal;

use Phil\Availability\Internal\Spans;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Spans::class)]
final class SpansTest extends TestCase
{
    public function testSpansThatOverlapOrTouchAreMadeOne(): void
    {
        self::assertSame([[0, 4], [5, 9]], Spans::merge([[5, 9], [2, 4], [0, 2], [6, 7], [3, 3], [12, 10]]));
        self::assertSame([], Spans::merge([]));
    }

    public function testCutsAreTakenAway(): void
    {
        self::assertSame([[0, 2], [4, 6], [8, 10]], Spans::subtract([[0, 10]], [[6, 8], [2, 4]]));
        self::assertSame([[2, 8]], Spans::subtract([[0, 10]], [[-5, 2], [8, 15]]));
        self::assertSame([], Spans::subtract([[2, 8]], [[2, 8]]));
        self::assertSame([[2, 8]], Spans::subtract([[2, 8]], [[0, 2], [8, 9], [5, 5]]));
        self::assertSame([[0, 1], [6, 7]], Spans::subtract([[0, 3], [5, 7]], [[1, 6]]));
    }

    /**
     * Compared, unit by unit, with what a span covers.
     */
    public function testAnySpansAreMergedAndCutAsUnitsAre(): void
    {
        $random = new Randomizer(new Mt19937(20271224));

        for ($round = 0; $round < 300; ++$round) {
            $spans = $this->spans($random);
            $cuts = $this->spans($random);
            $merged = Spans::merge($spans);
            $left = Spans::subtract($spans, $cuts);

            self::assertSame($this->units($spans), $this->units($merged));
            self::assertSame(array_values(array_diff($this->units($spans), $this->units($cuts))), $this->units($left));
            $this->assertApart($merged);
            $this->assertApart($left);
        }
    }

    /**
     * @return list<array{int, int}>
     */
    private function spans(Randomizer $random): array
    {
        $spans = [];

        for ($count = $random->getInt(0, 6); $count > 0; --$count) {
            $from = $random->getInt(0, 40);
            $spans[] = [$from, $from + $random->getInt(0, 10)];
        }

        return $spans;
    }

    /**
     * @param list<array{int, int}> $spans
     *
     * @return list<int>
     */
    private function units(array $spans): array
    {
        return array_values(array_filter(range(0, 60), static fn (int $unit): bool => array_any($spans, static fn (array $span): bool => $span[0] <= $unit && $unit < $span[1])));
    }

    /**
     * @param list<array{int, int}> $spans
     */
    private function assertApart(array $spans): void
    {
        $previous = -1;

        foreach ($spans as [$from, $until]) {
            self::assertGreaterThan($previous, $from);
            self::assertGreaterThan($from, $until);
            $previous = $until;
        }
    }
}
