<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAccess;

/**
 * Ada plans everything; a content is verified by who answers for it.
 */
final readonly class TeamAccess implements ExpiryAccess
{
    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        return $actor === $reviewer || 'ada' === $actor;
    }

    #[Override]
    public function mayPlan(string $actor, Publication $publication): bool
    {
        return 'ada' === $actor;
    }
}
