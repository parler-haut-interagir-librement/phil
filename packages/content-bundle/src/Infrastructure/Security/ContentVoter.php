<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Security;

use Override;
use Phil\ContentBundle\Application\Contract\ContentOwners;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decides the rights of `phil_content.permissions`, kind by kind: each `ContentPermission` asks the role the kind gives
 * the right, and on a content that is not the user's own — by `ContentOwners`, someone else's when nobody is known —
 * the role of `others` as well. A resource key asks the right of the kind alone: create, or see the kind in a list.
 *
 * A kind that is not a root of `phil_content.roots` is not decided here, so it is refused unless another voter allows it.
 *
 * @extends Voter<string, ContentReference|string>
 */
final class ContentVoter extends Voter
{
    /**
     * @param array<string, array<string, string>> $roles the role of each right, by kind then by right
     */
    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly array $roles,
        private readonly ?ContentOwners $owners = null,
    ) {
    }

    #[Override]
    public function supportsAttribute(string $attribute): bool
    {
        return ContentPermission::tryFrom($attribute) instanceof ContentPermission;
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        $kind = $subject instanceof ContentReference ? $subject->resourceKey : $subject;

        return $this->supportsAttribute($attribute) && \is_string($kind) && isset($this->roles[$kind]);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $permission = ContentPermission::from($attribute);
        $kind = $subject instanceof ContentReference ? $subject->resourceKey : $subject;

        if (!$this->holds($token, $kind, $permission, $vote)) {
            return false;
        }

        if (!$subject instanceof ContentReference || ContentPermission::Others === $permission || $this->owns($token, $subject)) {
            return true;
        }

        return $this->holds($token, $kind, ContentPermission::Others, $vote);
    }

    private function holds(TokenInterface $token, string $kind, ContentPermission $permission, ?Vote $vote): bool
    {
        $role = $this->roles[$kind][$permission->key()];

        if ($this->decisions->decide($token, [$role])) {
            return true;
        }

        $vote?->addReason(\sprintf('The right "%s" of "%s" asks "%s".', $permission->key(), $kind, $role));

        return false;
    }

    private function owns(TokenInterface $token, ContentReference $content): bool
    {
        $user = $token->getUserIdentifier();

        return '' !== $user && $this->owners?->ownerOf($content) === $user;
    }
}
