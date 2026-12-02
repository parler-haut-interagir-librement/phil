<?php

declare(strict_types=1);

namespace Phil\Reputation;

use Phil\TrustLevels\Activity;

/**
 * Feeds the reputation to phil/trust-levels as one more metric of the activity, so that a level can ask for recognized
 * help next to counts of acts: `at_least: {reputation: 200}`. The reputation alone opens no privilege: the ladder
 * decides.
 */
final class ReputationMetric
{
    public const string DEFAULT_METRIC = 'reputation';

    private function __construct()
    {
    }

    public static function into(Activity $activity, Standing $standing, string $metric = self::DEFAULT_METRIC): Activity
    {
        return new Activity($activity->joinedAt, [...$activity->counts, $metric => $standing->points]);
    }
}
