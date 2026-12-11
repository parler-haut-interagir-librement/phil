<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Score;

use InvalidArgumentException;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Fraction::class)]
#[CoversClass(Credit::class)]
#[CoversClass(Step::class)]
final class FractionTest extends TestCase
{
    public function testItKeepsItselfReduced(): void
    {
        $share = Fraction::of(4, 6);

        self::assertSame(2, $share->numerator);
        self::assertSame(3, $share->denominator);
        self::assertSame('2/3', $share->toString());
        self::assertSame('0', Fraction::of(0, 5)->toString());
        self::assertSame(1, Fraction::of(0, 5)->denominator);
        self::assertSame('1', Fraction::of(7, 7)->toString());
        self::assertSame('1/2', Fraction::percent(50)->toString());
        self::assertSame('1/1000000', Fraction::of(1, Fraction::MAX_TERM)->toString());
    }

    public function testTheWholeShares(): void
    {
        self::assertTrue(Fraction::zero()->isZero());
        self::assertFalse(Fraction::zero()->isOne());
        self::assertTrue(Fraction::one()->isOne());
        self::assertFalse(Fraction::one()->isZero());
        self::assertFalse(Fraction::of(1, 2)->isOne());
        self::assertFalse(Fraction::of(1, 2)->isZero());
    }

    public function testItComparesExactly(): void
    {
        self::assertTrue(Fraction::of(2, 3)->exceeds(Fraction::of(1, 2)));
        self::assertFalse(Fraction::of(1, 2)->exceeds(Fraction::of(2, 3)));
        self::assertFalse(Fraction::of(1, 2)->exceeds(Fraction::of(2, 4)));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function outOfRange(): iterable
    {
        yield 'negative' => [-1, 2];
        yield 'above one' => [3, 2];
        yield 'zero denominator' => [0, 0];
        yield 'negative denominator' => [-1, -2];
        yield 'large denominator' => [1, Fraction::MAX_TERM + 1];
    }

    #[DataProvider('outOfRange')]
    public function testItRefusesASharesOutOfRange(int $numerator, int $denominator): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('not %d/%d.', $numerator, $denominator));

        Fraction::of($numerator, $denominator);
    }

    public function testItReadsWhatItWrote(): void
    {
        self::assertSame('2/3', Fraction::fromString('2/3')->toString());
        self::assertSame('1', Fraction::fromString('1')->toString());
        self::assertSame('1/2', Fraction::fromString('2/4')->toString());

        foreach (['x2/3', "1\n", '2/x3'] as $text) {
            try {
                Fraction::fromString($text);
                self::fail(\sprintf('"%s" is not a share.', $text));
            } catch (InvalidArgumentException) {
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A share is written "n/d", "0" or "1".');

        Fraction::fromString('2/3 ');
    }

    public function testACreditIsAShareWithItsSteps(): void
    {
        $steps = [new Step('choice.right', ['count' => 1])];

        self::assertTrue(Credit::full($steps)->isFull());
        self::assertFalse(Credit::full($steps)->isPending());
        self::assertSame($steps, Credit::full($steps)->steps);
        self::assertFalse(Credit::none($steps)->isFull());
        self::assertTrue(Credit::none($steps)->share?->isZero());
        self::assertSame('1/2', Credit::of(Fraction::of(1, 2), $steps)->share?->toString());
        self::assertFalse(Credit::of(Fraction::of(1, 2), $steps)->isFull());
        self::assertTrue(Credit::pending()->isPending());
        self::assertFalse(Credit::pending()->isFull());
        self::assertSame([['code' => 'manual.pending', 'parameters' => []]], array_map(static fn (Step $step): array => $step->toArray(), Credit::pending()->steps));
        self::assertSame(['code' => 'choice.right', 'parameters' => ['count' => 1]], $steps[0]->toArray());
    }
}
