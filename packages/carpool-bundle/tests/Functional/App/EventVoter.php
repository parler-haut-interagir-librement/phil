<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Functional\App;

use Override;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Infrastructure\Security\VotedEventAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Everyone signed in takes part in every event, but `outsider`; `organiser` is of the team.
 *
 * @extends Voter<string, CarpoolEvent>
 */
final class EventVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof CarpoolEvent && \in_array($attribute, [VotedEventAccess::JOIN, VotedEventAccess::TEAM], true);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return VotedEventAccess::TEAM === $attribute ? 'organiser' === $token->getUserIdentifier() : 'outsider' !== $token->getUserIdentifier();
    }
}
