<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\PlanOperation;

/**
 * Ada plans everything, and Bob names who answers for a content; it is verified by that person.
 */
final readonly class TeamAccess implements ExpiryAccess
{
    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        return $actor === $reviewer || 'ada' === $actor;
    }

    #[Override]
    public function mayPlan(string $actor, Publication $publication, PlanOperation $operation, ?string $action, ?string $target): bool
    {
        return 'ada' === $actor || ('bob' === $actor && PlanOperation::Assign === $operation);
    }
}
