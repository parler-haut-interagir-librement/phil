<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Security;

use Override;
use Phil\ReputationBundle\Application\Contract\CurrentMemberInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who moderates the reputation: {@see self::REVIEW} opens the pages of the moderators, and {@see self::CORRECT}, asked
 * on a member's identifier, lets one correct that member, never oneself. Both ask for the role of the configuration.
 *
 * @extends Voter<string, string|null>
 */
final class ReputationVoter extends Voter
{
    public const string REVIEW = 'PHIL_REPUTATION_REVIEW';

    public const string CORRECT = 'PHIL_REPUTATION_CORRECT';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly CurrentMemberInterface $current,
        private readonly string $role,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::REVIEW => null === $subject,
            self::CORRECT => \is_string($subject),
            default => false,
        };
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (!$this->decisions->decide($token, [$this->role])) {
            $vote?->addReason('The user does not hold the role of the moderators of the reputation.');

            return false;
        }

        if (self::CORRECT === $attribute && $subject === $this->current->current()) {
            $vote?->addReason('Nobody corrects their own reputation.');

            return false;
        }

        return true;
    }
}
