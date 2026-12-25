<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Application\Contract;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Throwable;

/**
 * An activation that can refuse a tenant before anything changes. {@see TenantContext} asks every guarded activation
 * before the first `activate()`: a refusal leaves the unit of work where it was — its tenant, its filter, its
 * connection and the transaction open on it.
 */
interface GuardedActivation extends TenantActivation
{
    /**
     * Returns when the tenant can be entered, throws when it cannot. It changes nothing.
     *
     * @throws Throwable the refusal, which reaches the caller of the context as it is
     */
    public function assertCanActivate(TenantId $tenant): void;
}
