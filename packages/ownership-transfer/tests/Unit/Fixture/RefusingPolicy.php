<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit\Fixture;

use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;
use Phil\OwnershipTransfer\ResourceRef;

/**
 * A policy that lets everyone force a transfer, and refuses the recipients named in `$refused` and the roles named in
 * `$refusedRoles`, which a test changes between calls.
 */
final class RefusingPolicy implements TransferPolicyInterface
{
    /** @var list<string> */
    public array $refused = [];

    /** @var list<string> */
    public array $refusedRoles = [];

    public function mayReceive(ResourceRef $resource, string $member): bool
    {
        return !\in_array($member, $this->refused, true);
    }

    public function mayKeep(ResourceRef $resource, string $role): bool
    {
        return !\in_array($role, $this->refusedRoles, true);
    }

    public function mayForce(string $member, ResourceRef $resource): bool
    {
        return true;
    }
}
