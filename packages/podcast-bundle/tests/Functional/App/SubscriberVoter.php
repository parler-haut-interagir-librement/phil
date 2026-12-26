<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Functional\App;

use Override;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Infrastructure\Security\VotersAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The voter of the documentation: the members with the role hear the episodes for the subscribers.
 *
 * @extends Voter<string, Podcast>
 */
final class SubscriberVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return VotersAccess::ATTRIBUTE === $attribute && $subject instanceof Podcast;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array('ROLE_SUBSCRIBER', $token->getRoleNames(), true);
    }
}
