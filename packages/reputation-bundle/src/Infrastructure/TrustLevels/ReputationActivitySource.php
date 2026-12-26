<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\TrustLevels;

use Override;
use Phil\Reputation\ReputationMetric;
use Phil\ReputationBundle\Application\Standings;
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

/**
 * Adds the reputation to what the application measures of a member, so that a level of phil/trust-levels can ask for it
 * next to counts of acts. A member the application does not measure stays unmeasured.
 */
final readonly class ReputationActivitySource implements ActivitySourceInterface
{
    public function __construct(
        private ActivitySourceInterface $inner,
        private Standings $standings,
        private string $metric = ReputationMetric::DEFAULT_METRIC,
    ) {
    }

    #[Override]
    public function activityOf(string $member): ?Activity
    {
        $activity = $this->inner->activityOf($member);

        return $activity instanceof Activity ? ReputationMetric::into($activity, $this->standings->of($member), $this->metric) : null;
    }

    #[Override]
    public function members(?string $after, int $limit): array
    {
        return $this->inner->members($after, $limit);
    }
}
