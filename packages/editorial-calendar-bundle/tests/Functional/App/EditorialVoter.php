<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Functional\App;

use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * The three rights of the calendar, by role.
 *
 * @extends Voter<string, PlannedItem|null>
 */
final class EditorialVoter extends Voter
{
    private const array ROLES = [VotersAccess::VIEW => 'ROLE_VIEWER', VotersAccess::PLAN => 'ROLE_PLANNER', VotersAccess::PUBLISH => 'ROLE_PUBLISHER'];

    public function __construct(
        private readonly RoleHierarchyInterface $roles,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return isset(self::ROLES[$attribute]);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array(self::ROLES[$attribute] ?? '', $this->roles->getReachableRoleNames($token->getRoleNames()), true);
    }
}
