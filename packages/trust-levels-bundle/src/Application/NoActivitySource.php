<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application;

use Override;
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

/**
 * Knows no member: the default until the application gives its activity, so that evaluations change nothing.
 */
final readonly class NoActivitySource implements ActivitySourceInterface
{
    #[Override]
    public function activityOf(string $member): ?Activity
    {
        return null;
    }

    #[Override]
    public function members(?string $after, int $limit): array
    {
        return [];
    }
}
