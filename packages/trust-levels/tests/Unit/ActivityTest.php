<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Activity::class)]
final class ActivityTest extends TestCase
{
    public function testTheCountsAreReadByName(): void
    {
        $joined = new DateTimeImmutable('2026-11-01');
        $activity = new Activity($joined, ['approved_contributions' => 4, 'upheld_reports' => 0]);

        self::assertSame($joined, $activity->joinedAt);
        self::assertSame(['approved_contributions' => 4, 'upheld_reports' => 0], $activity->counts);
        self::assertSame(4, $activity->count('approved_contributions'));
        self::assertSame(0, $activity->count('upheld_reports'));
        self::assertSame(0, $activity->count('unknown'));
    }

    public function testSixtyFourMetricsAtTheMost(): void
    {
        $counts = [];

        for ($i = 0; $i < 64; ++$i) {
            $counts['m'.$i] = $i;
        }

        self::assertCount(64, new Activity(new DateTimeImmutable(), $counts)->counts);

        $counts['m64'] = 1;
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('An activity gives at most 64 metrics.');

        new Activity(new DateTimeImmutable(), $counts);
    }

    public function testACountIsAWholeNumberFromZero(): void
    {
        foreach ([-1, '3', 1.5] as $count) {
            try {
                new Activity(new DateTimeImmutable(), ['visits' => $count]);
                self::fail('The count is refused.');
            } catch (InvalidTrustLevel $refused) {
                self::assertSame('The metric "visits" counts a whole number from zero.', $refused->getMessage());
            }
        }
    }

    public function testAMetricIsAName(): void
    {
        $this->expectException(InvalidTrustLevel::class);

        new Activity(new DateTimeImmutable(), [7 => 1]);
    }
}
