<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Thresholds;
use Phil\DuplicateDetector\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Thresholds::class)]
#[CoversClass(Verdict::class)]
#[CoversClass(InvalidConfiguration::class)]
final class ThresholdsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $thresholds = new Thresholds();

        self::assertSame(10.0, $thresholds->duplicate);
        self::assertSame(4.0, $thresholds->review);
    }

    /**
     * @return iterable<string, array{float, Verdict}>
     */
    public static function verdicts(): iterable
    {
        yield 'far above' => [30.0, Verdict::Duplicate];
        yield 'at the duplicate threshold' => [10.0, Verdict::Duplicate];
        yield 'just below it' => [9.999, Verdict::Review];
        yield 'at the review threshold' => [4.0, Verdict::Review];
        yield 'just below the review threshold' => [3.999, Verdict::Distinct];
        yield 'negative' => [-12.0, Verdict::Distinct];
    }

    #[DataProvider('verdicts')]
    public function testTheVerdictOfAScore(float $score, Verdict $verdict): void
    {
        self::assertSame($verdict, new Thresholds()->verdict($score));
    }

    public function testThresholdsMayBeNegative(): void
    {
        $thresholds = new Thresholds(0.0, -2.0);

        self::assertSame(Verdict::Duplicate, $thresholds->verdict(0.0));
        self::assertSame(Verdict::Review, $thresholds->verdict(-2.0));
        self::assertSame(Verdict::Distinct, $thresholds->verdict(-2.5));
    }

    /**
     * @return iterable<string, array{float, float, string}>
     */
    public static function refused(): iterable
    {
        yield 'equal' => [4.0, 4.0, 'got 4 and 4'];
        yield 'inverted' => [3.0, 4.0, 'got 3 and 4'];
        yield 'infinite duplicate' => [\INF, 4.0, 'got INF and 4'];
        yield 'infinite review' => [10.0, -\INF, 'got 10 and -INF'];
        yield 'not a number' => [\NAN, 4.0, 'got NAN and 4'];
    }

    #[DataProvider('refused')]
    public function testThresholdsOutOfOrderAreRefused(float $duplicate, float $review, string $got): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The threshold of duplicates is finite and above the threshold of review; '.$got.'.');

        new Thresholds($duplicate, $review);
    }

    public function testTheVerdictsHaveStableValues(): void
    {
        self::assertSame(['duplicate', 'review', 'distinct'], array_map(static fn (Verdict $verdict): string => $verdict->value, Verdict::cases()));
    }
}
