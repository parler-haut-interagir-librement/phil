<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Phil\ShareLinks\SharedResource;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The application's rule: only the attribute of the management page, and only on the resources a test owns.
 */
final class OwnerVoter implements AuthorizationCheckerInterface
{
    /** @var list<string> */
    public array $owned = ['document/handbook'];

    #[Override]
    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        return 'PHIL_SHARE_LINKS_MANAGE' === $attribute
            && $subject instanceof SharedResource
            && \in_array($subject->type.'/'.$subject->id, $this->owned, true);
    }
}
