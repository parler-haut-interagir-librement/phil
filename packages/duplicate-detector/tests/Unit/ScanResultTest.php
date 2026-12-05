<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Comparison;
use Phil\DuplicateDetector\ScanResult;
use Phil\DuplicateDetector\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScanResult::class)]
final class ScanResultTest extends TestCase
{
    public function testItSplitsDuplicatesFromPairsToReview(): void
    {
        $duplicate = new Comparison('a', 'b', [], 12.0, Verdict::Duplicate);
        $review = new Comparison('a', 'c', [], 5.0, Verdict::Review);
        $other = new Comparison('d', 'e', [], 11.0, Verdict::Duplicate);
        $result = new ScanResult([$duplicate, $other, $review], 40);

        self::assertSame([$duplicate, $other], $result->duplicates());
        self::assertSame([$review], $result->toReview());
        self::assertSame(40, $result->compared);
        self::assertSame([], $result->oversized);
        self::assertFalse($result->truncated);
        self::assertTrue($result->isComplete());
    }

    public function testTheListsAreReindexed(): void
    {
        $review = new Comparison('a', 'c', [], 5.0, Verdict::Review);
        $duplicate = new Comparison('a', 'b', [], 12.0, Verdict::Duplicate);
        $result = new ScanResult([$review, $duplicate], 2);

        self::assertSame([0 => $duplicate], $result->duplicates());
        self::assertSame([0 => $review], new ScanResult([$duplicate, $review], 2)->toReview());
    }

    public function testAResultWithAnOversizedBlockOrTruncatedIsNotComplete(): void
    {
        $oversized = new ScanResult([], 0, ['0:h3z' => 900]);
        $truncated = new ScanResult([], 10, [], true);

        self::assertSame(['0:h3z' => 900], $oversized->oversized);
        self::assertFalse($oversized->isComplete());
        self::assertTrue($truncated->truncated);
        self::assertFalse($truncated->isComplete());
    }
}
