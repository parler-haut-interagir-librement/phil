<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Security;

use Override;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Identifier;
use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Application\SpaceAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The permissions of a space in Symfony Security: `is_granted('forum.post', space)`, the space a `SpaceRef`, and
 * `PHIL_SPACES_MANAGE` for the pages of its modules. A permission no installed module declares is refused.
 *
 * @extends Voter<string, SpaceRef>
 */
final class SpaceVoter extends Voter
{
    public const string MANAGE = 'PHIL_SPACES_MANAGE';

    public function __construct(
        private readonly SpaceAccess $access,
    ) {
    }

    #[Override]
    public function supportsAttribute(string $attribute): bool
    {
        if (self::MANAGE === $attribute) {
            return true;
        }

        try {
            Identifier::permission($attribute);
        } catch (InvalidSpace) {
            return false;
        }

        return true;
    }

    #[Override]
    public function supportsType(string $subjectType): bool
    {
        return SpaceRef::class === $subjectType;
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof SpaceRef && $this->supportsAttribute($attribute);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $isGranted = self::MANAGE === $attribute
            ? $this->access->manages($token->getUser(), $subject)
            : $this->access->allows($token->getUser(), $attribute, $subject);

        if (!$isGranted) {
            $vote?->addReason('No role of the person in this space gives this right, or its module is not active.');
        }

        return $isGranted;
    }
}
