<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Application\Contract;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;

/**
 * The host the links to a tenant name when no request gives one: in a worker, a command, or work done within the
 * tenant. An application that has its own {@see HostTenants} writes this port beside it.
 */
interface TenantHosts
{
    /**
     * @return ?string the host alone, in lowercase and in its ASCII form, never an alias; `null` for a tenant without a
     *                 host of its own
     */
    public function hostOf(TenantId $tenant): ?string;
}
