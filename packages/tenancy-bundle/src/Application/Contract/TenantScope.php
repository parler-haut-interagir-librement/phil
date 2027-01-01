<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Application\Contract;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * What surrounds the work done in a tenant and ends with it, unlike a {@see TenantActivation}, which a request enters
 * too: the host of the links.
 */
interface TenantScope
{
    /**
     * Runs work already entered in the tenant, then restores what was there before, even when the work fails.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(TenantId $tenant, callable $work): mixed;
}
