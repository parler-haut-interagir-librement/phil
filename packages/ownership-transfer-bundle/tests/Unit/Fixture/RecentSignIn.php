<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Symfony Security as far as the sudo mode goes: the attributes granted, and, for one refused, a vote that asks for a
 * new sign-in, as the authenticated voter casts it.
 */
final class RecentSignIn implements AuthorizationCheckerInterface
{
    /** @var list<mixed> the attributes asked, in order */
    public array $asked = [];

    /**
     * @param list<string> $granted
     */
    public function __construct(
        public array $granted = [],
    ) {
    }

    #[Override]
    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        $this->asked[] = $attribute;
        $granted = \in_array($attribute, $this->granted, true);
        $vote = new Vote();
        $vote->result = $granted ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;

        if (!$granted && \is_string($attribute)) {
            $vote->requestReAuthentication($attribute);
        }

        if ($accessDecision instanceof AccessDecision) {
            $accessDecision->isGranted = $granted;
            $accessDecision->votes[] = $vote;
        }

        return $granted;
    }
}
