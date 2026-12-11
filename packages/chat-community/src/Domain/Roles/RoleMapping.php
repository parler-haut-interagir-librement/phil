<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Roles;

use InvalidArgumentException;

/**
 * The site's roles and the server roles each one gives, one way. Only the server roles named here are managed: a
 * role the server's administrators give by hand is never removed.
 */
final readonly class RoleMapping
{
    /**
     * @param array<string, list<string>> $serviceRolesBySiteRole
     */
    public function __construct(
        public array $serviceRolesBySiteRole,
    ) {
        foreach ($serviceRolesBySiteRole as $siteRole => $serviceRoles) {
            if ('' === $siteRole || \in_array('', $serviceRoles, true)) {
                throw new InvalidArgumentException('A mapped role needs a name on the site and an id on the service.');
            }
        }
    }

    /**
     * @return list<string>
     */
    public function managedRoles(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->serviceRolesBySiteRole))));
    }

    /**
     * @param list<string> $siteRoles
     *
     * @return list<string>
     */
    public function serviceRolesFor(array $siteRoles): array
    {
        $serviceRoles = [];

        foreach ($siteRoles as $siteRole) {
            $serviceRoles = [...$serviceRoles, ...$this->serviceRolesBySiteRole[$siteRole] ?? []];
        }

        return array_values(array_unique($serviceRoles));
    }

    /**
     * What to change on the server so that a member holds the roles their site roles give, and no other managed one.
     *
     * @param list<string> $siteRoles
     * @param list<string> $currentServiceRoles
     */
    public function changes(array $siteRoles, array $currentServiceRoles): RoleChanges
    {
        $wanted = $this->serviceRolesFor($siteRoles);
        $heldManaged = array_intersect($currentServiceRoles, $this->managedRoles());

        return new RoleChanges(
            array_values(array_diff($wanted, $currentServiceRoles)),
            array_values(array_diff($heldManaged, $wanted)),
        );
    }
}
