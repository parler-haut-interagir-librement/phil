<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\Security;

use Override;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * `is_granted('PHIL_AGE_GATE', table)`, the subject an `AgeRestrictedInterface` or a minimum age: granted only when the
 * visitor's signal for the visit reaches it. The account signed in plays no part, as the age is never tied to it.
 *
 * @extends Voter<string, int|AgeRestrictedInterface>
 */
final class AgeGateVoter extends Voter
{
    public const string ATTRIBUTE = 'PHIL_AGE_GATE';

    public function __construct(
        private readonly AgeCheck $check,
    ) {
    }

    #[Override]
    public function supportsAttribute(string $attribute): bool
    {
        return self::ATTRIBUTE === $attribute;
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ATTRIBUTE === $attribute && (\is_int($subject) || $subject instanceof AgeRestrictedInterface);
    }

    /**
     * The reason names the decision, so that a page tells a visitor to answer from one refused.
     */
    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $decision = $this->check->decide($subject);
        $vote?->addReason(\sprintf('The age gate decided "%s".', $decision->value));

        return $decision->allows();
    }
}
