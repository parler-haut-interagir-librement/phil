<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Contract;

use Phil\OwnershipTransfer\ResourceRef;

/**
 * The application's own record of who owns what. The library never keeps ownership itself: it asks who owns a
 * resource, and it asks the application to move it once a transfer is accepted or forced.
 */
interface OwnerRegistryInterface
{
    /**
     * The member who owns the resource, or null when it has none or the application does not know it.
     */
    public function ownerOf(ResourceRef $resource): ?string;

    /**
     * Makes the recipient the owner of the resource and, when a role is given, leaves the former owner that role on it,
     * such as `editor` or `viewer`; without one, the former owner keeps no access through ownership. Called once per
     * transfer, before the library records it: when it throws, nothing is recorded.
     *
     * @param string|null $from the former owner, null when the resource had none
     */
    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void;
}
