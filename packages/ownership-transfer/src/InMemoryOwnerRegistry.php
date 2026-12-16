<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;

/**
 * The owners of the tests and of a script: who owns each resource, and the roles former owners kept.
 */
final class InMemoryOwnerRegistry implements OwnerRegistryInterface
{
    /** @var array<string, string> the owner of each resource, by its key */
    private array $owners = [];

    /** @var array<string, array<string, string>> the roles kept on each resource, by its key, then by member */
    private array $roles = [];

    /**
     * Makes the member the owner of the resource, as the application does when the resource is created.
     */
    public function own(ResourceRef $resource, string $member): void
    {
        $this->owners[$resource->key()] = $member;
    }

    public function ownerOf(ResourceRef $resource): ?string
    {
        return $this->owners[$resource->key()] ?? null;
    }

    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void
    {
        $key = $resource->key();
        $this->owners[$key] = $to;
        unset($this->roles[$key][$to]);

        if (null !== $from && null !== $keptRole) {
            $this->roles[$key][$from] = $keptRole;
        }
    }

    /**
     * The role the member kept on the resource as a former owner, if any.
     */
    public function roleOf(ResourceRef $resource, string $member): ?string
    {
        return $this->roles[$resource->key()][$member] ?? null;
    }
}
