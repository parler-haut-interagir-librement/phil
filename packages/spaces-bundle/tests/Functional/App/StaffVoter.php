<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Functional\App;

use Override;
use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The staff of the application manages every space, as the documentation suggests.
 *
 * @extends Voter<string, SpaceRef>
 */
final class StaffVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return SpaceVoter::MANAGE === $attribute && $subject instanceof SpaceRef;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array('ROLE_STAFF', $token->getRoleNames(), true);
    }
}
