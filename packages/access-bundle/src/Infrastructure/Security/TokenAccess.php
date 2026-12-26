<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Infrastructure\Security;

use Phil\AccessBundle\Application\AccessModel;
use Phil\AccessBundle\Application\AccessSubject;
use Phil\AccessBundle\Application\Contract\AccessibleItem;
use Phil\AccessBundle\Application\Contract\CurrentMember;
use Phil\AccessBundle\Application\Contract\UserMember;
use Phil\AccessBundle\Application\ItemAccess;
use Phil\AccessBundle\Application\ViewAs;
use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Subject;
use Symfony\Component\Security\Core\Authentication\Token\OfflineTokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Answers a voter for the person its token is about: the request's subject, or, for the offline token of
 * `isGrantedForUser()`, the user named — a visitor without one —, whom "view as" never changes. A user no member is
 * known for is refused.
 */
final readonly class TokenAccess
{
    public function __construct(
        private ItemAccess $access,
        private CurrentMember $members,
        private ?ViewAs $viewAs = null,
    ) {
    }

    public function can(TokenInterface $token, string $level, AccessibleItem|ResourceReference $item): bool
    {
        if (!$token instanceof OfflineTokenInterface) {
            return $this->access->can($level, $item);
        }

        $user = $token->getUser();

        if (!$user instanceof UserInterface) {
            return $this->access->allows(Subject::of(ResourceReference::of(AccessModel::VISITOR, AccessSubject::ANONYMOUS)), $level, $item);
        }

        $member = $this->member($user);

        return $member instanceof MemberId && $this->access->allows(Subject::of($member->reference()), $level, $item);
    }

    public function mayViewAs(TokenInterface $token): bool
    {
        if (!$this->viewAs instanceof ViewAs) {
            return false;
        }

        if (!$token instanceof OfflineTokenInterface) {
            return $this->viewAs->isAllowed();
        }

        $user = $token->getUser();
        $member = $user instanceof UserInterface ? $this->member($user) : null;

        return $member instanceof MemberId && $this->viewAs->isAllowedTo($member);
    }

    private function member(UserInterface $user): ?MemberId
    {
        return $this->members instanceof UserMember ? $this->members->of($user) : null;
    }
}
