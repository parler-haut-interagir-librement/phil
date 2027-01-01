<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Contract;

/**
 * Whose the addresses and the only content of a kind are, in an application of several tenants. The bundle implements it
 * with `Infrastructure\Tenancy\ScopedKinds`, on `phil/tenancy-bundle`; without that bundle
 * every kind is shared (`SharedByAll`).
 */
interface ContentTenant
{
    /**
     * The reference of the tenant at work for a kind whose contents each belong to one tenant, `''` for a kind every
     * tenant shares, and `null` when a kind of the first sort is asked for outside any tenant: nothing of it is found
     * then, and a write is refused.
     */
    public function of(string $resourceKey): ?string;
}
