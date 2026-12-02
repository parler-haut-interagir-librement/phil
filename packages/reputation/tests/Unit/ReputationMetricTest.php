<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use DateTimeImmutable;
use Phil\Reputation\ReputationMetric;
use Phil\Reputation\Standing;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\Requirement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReputationMetric::class)]
final class ReputationMetricTest extends TestCase
{
    public function testTheReputationJoinsTheActivityAsAMetric(): void
    {
        $joinedAt = new DateTimeImmutable('2026-01-01');
        $activity = ReputationMetric::into(new Activity($joinedAt, ['approved_contributions' => 3]), new Standing('ada', 250, 0, 200));

        self::assertSame($joinedAt, $activity->joinedAt);
        self::assertSame(['approved_contributions' => 3, 'reputation' => 250], $activity->counts);
    }

    public function testTheMetricMayBeNamed(): void
    {
        $activity = ReputationMetric::into(new Activity(new DateTimeImmutable('2026-01-01'), ['recognized_help' => 1]), new Standing('ada', 12, 0, 200), 'recognized_help');

        self::assertSame(['recognized_help' => 12], $activity->counts);
        self::assertSame('reputation', ReputationMetric::DEFAULT_METRIC);
    }

    public function testALevelAsksForRecognizedHelp(): void
    {
        $level = new Level('regular', [Requirement::atLeast('reputation', 200)]);
        $joinedAt = new DateTimeImmutable('2026-01-01');
        $now = new DateTimeImmutable('2026-12-01');

        self::assertTrue($level->isReachedBy(ReputationMetric::into(new Activity($joinedAt), new Standing('ada', 200, 0, 200)), $now));
        self::assertFalse($level->isReachedBy(ReputationMetric::into(new Activity($joinedAt), new Standing('ada', 199, 0, 200)), $now));
    }
}
