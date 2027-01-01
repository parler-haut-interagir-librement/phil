<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Contract;

use Phil\OwnershipTransfer\ResourceRef;

/**
 * Who may receive a resource, which roles a former owner may keep, and who may force a transfer. The library asks when
 * an offer is made, again when it is accepted, and when a transfer is forced.
 */
interface TransferPolicyInterface
{
    /**
     * Whether the member may become the owner of the resource: an application refuses, for instance, a member who
     * already holds an active order, or one who reached the number of groups it may own.
     */
    public function mayReceive(ResourceRef $resource, string $member): bool;

    /**
     * Whether the former owner may keep that role on the resource once it changed hands. Asked again when the offer is
     * accepted, for a role withdrawn meanwhile.
     */
    public function mayKeep(ResourceRef $resource, string $role): bool;

    /**
     * Whether the member may move the resource without an offer, such as an administrator handling a request.
     */
    public function mayForce(string $member, ResourceRef $resource): bool;
}
