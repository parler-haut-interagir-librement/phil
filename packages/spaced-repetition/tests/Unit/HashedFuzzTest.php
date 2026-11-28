<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use Phil\SpacedRepetition\Fuzz\HashedFuzz;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HashedFuzz::class)]
final class HashedFuzzTest extends TestCase
{
    public function testTheFractionIsTheFirstFiftyTwoBitsOfTheHash(): void
    {
        $expected = hexdec(substr(hash('xxh3', "card-1\0".'3'), 0, 13)) / 2 ** 52;

        self::assertSame($expected, new HashedFuzz()->fraction('card-1', 3));
    }

    public function testTheFractionIsStableAndSpread(): void
    {
        $fuzz = new HashedFuzz();
        $seen = [];

        for ($reps = 1; $reps <= 2_000; ++$reps) {
            $fraction = $fuzz->fraction('card', $reps);
            self::assertGreaterThanOrEqual(0.0, $fraction);
            self::assertLessThan(1.0, $fraction);
            self::assertSame($fraction, $fuzz->fraction('card', $reps));
            $seen[(int) floor($fraction * 10)] = true;
        }

        self::assertCount(10, $seen);
        self::assertNotSame($fuzz->fraction('a', 1), $fuzz->fraction('b', 1));
        // The separator keeps « a1 » at review 1 apart from « a » at review 11.
        self::assertNotSame($fuzz->fraction('a1', 1), $fuzz->fraction('a', 11));
    }
}
