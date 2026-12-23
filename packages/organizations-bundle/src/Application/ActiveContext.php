<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application;

use Phil\OrganizationsBundle\Domain\Model\Organization;

/**
 * The active organization of a member, with the roles and the permissions they have in it at the moment it is read.
 */
final readonly class ActiveContext
{
    public function __construct(
        public Organization $organization,
        /** The role the member chose to act in; null when they act in every role they hold. */
        public ?string $role,
        /** @var list<string> */
        public array $roles,
        /** @var list<string> */
        public array $permissions,
    ) {
    }

    public function can(string $permission): bool
    {
        return \in_array($permission, $this->permissions, true);
    }

    public function hasRole(string $role): bool
    {
        return \in_array($role, $this->roles, true);
    }
}
