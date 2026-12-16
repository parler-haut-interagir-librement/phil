<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;

/**
 * The default policy: anyone may receive a resource, the former owner may keep one of the roles named, `editor` or
 * `viewer` unless others are given, and only the administrators named may force a transfer. With no administrator
 * named, nobody forces: every transfer is an offer the recipient accepts.
 */
final readonly class NamedAdministrators implements TransferPolicyInterface
{
    /**
     * @param list<string> $administrators the members who may force a transfer
     * @param list<string> $roles          the roles a former owner may keep
     */
    public function __construct(
        private array $administrators = [],
        private array $roles = ['editor', 'viewer'],
    ) {
    }

    public function mayReceive(ResourceRef $resource, string $member): bool
    {
        return true;
    }

    public function mayKeep(ResourceRef $resource, string $role): bool
    {
        return \in_array($role, $this->roles, true);
    }

    public function mayForce(string $member, ResourceRef $resource): bool
    {
        return \in_array($member, $this->administrators, true);
    }
}
