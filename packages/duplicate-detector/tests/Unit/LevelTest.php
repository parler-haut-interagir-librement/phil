<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Level;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Level::class)]
#[CoversClass(InvalidConfiguration::class)]
final class LevelTest extends TestCase
{
    public function testItsWeightIsTheLogarithmInBaseTwoOfMOverU(): void
    {
        self::assertEqualsWithDelta(3.0, new Level(1.0, 0.8, 0.1)->weight(), 1e-12);
        self::assertEqualsWithDelta(-3.0, new Level(0.0, 0.1, 0.8)->weight(), 1e-12);
        self::assertEqualsWithDelta(0.0, new Level(0.5, 0.3, 0.3)->weight(), 1e-12);
    }

    public function testItKeepsItsValues(): void
    {
        $level = new Level(0.85, 0.05, 0.04);

        self::assertSame([0.85, 0.05, 0.04], [$level->atLeast, $level->m, $level->u]);
    }

    public function testTheBoundsAreIncludedForTheSimilarity(): void
    {
        self::assertSame(0.0, new Level(0.0, 0.5, 0.5)->atLeast);
        self::assertSame(1.0, new Level(1.0, 0.5, 0.5)->atLeast);
    }

    /**
     * @return iterable<string, array{float, float, float, string}>
     */
    public static function refused(): iterable
    {
        yield 'similarity below 0' => [-0.01, 0.5, 0.5, 'A level starts at a similarity from 0 to 1; got -0.01.'];
        yield 'similarity above 1' => [1.01, 0.5, 0.5, 'A level starts at a similarity from 0 to 1; got 1.01.'];
        yield 'similarity not a number' => [\NAN, 0.5, 0.5, 'A level starts at a similarity from 0 to 1; got NAN.'];
        yield 'm at 0' => [1.0, 0.0, 0.5, 'The probability m of a level is above 0 and below 1; got 0.'];
        yield 'm at 1' => [1.0, 1.0, 0.5, 'The probability m of a level is above 0 and below 1; got 1.'];
        yield 'u at 0' => [1.0, 0.5, 0.0, 'The probability u of a level is above 0 and below 1; got 0.'];
        yield 'u at 1' => [1.0, 0.5, 1.0, 'The probability u of a level is above 0 and below 1; got 1.'];
        yield 'u not a number' => [1.0, 0.5, \NAN, 'The probability u of a level is above 0 and below 1; got NAN.'];
    }

    #[DataProvider('refused')]
    public function testAValueOutOfItsBoundsIsRefused(float $atLeast, float $m, float $u, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Level($atLeast, $m, $u);
    }
}
