<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Application;

use Phil\TenancyBundle\Application\Contract\GuardedActivation;
use Phil\TenancyBundle\Application\Contract\TenantActivation;
use Phil\TenancyBundle\Application\Contract\TenantScope;
use Phil\TenancyBundle\Domain\Exception\NoActiveTenant;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Throwable;

/**
 * The tenant the current unit of work acts in: set once the request's tenant is resolved, a message's tenant
 * read from its stamp, or a command's tenant given on its command line. Entering and leaving a tenant carries
 * the change to every activation.
 *
 * `ActiveTenant` decides which tenant an account acts in; the context only holds the decision for the code that
 * runs after it.
 */
final class TenantContext
{
    private ?TenantId $current = null;

    /**
     * @param iterable<TenantActivation> $activations
     * @param TenantScope|null           $scope       surrounds the work of {@see self::within()}
     */
    public function __construct(
        private readonly iterable $activations = [],
        private readonly ?TenantScope $scope = null,
    ) {
    }

    public function current(): ?TenantId
    {
        return $this->current;
    }

    /**
     * @throws NoActiveTenant when the unit of work acts in no tenant
     */
    public function require(): TenantId
    {
        return $this->current ?? throw NoActiveTenant::outsideATenant();
    }

    /**
     * Enters a tenant on every activation. A {@see GuardedActivation} that refuses the tenant leaves everything as it
     * was, the tenant before included. An activation that fails leaves the unit of work in no tenant: every
     * activation is deactivated, the one that failed and those before it included, and the failure is thrown again.
     * Half an activation — the Doctrine filter on the new tenant, the cache still on the old one — never stands.
     */
    public function enter(TenantId $tenant): void
    {
        $this->assertCanEnter($tenant);
        $this->activateAll($tenant);
    }

    /**
     * Leaves the tenant on every activation, even when one of them fails; the first failure is thrown once every
     * activation has been reached.
     */
    public function leave(): void
    {
        $this->current = null;
        $failure = $this->deactivateAll();

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    /**
     * Runs work in a tenant, then returns to the tenant that was active before, or to none: after the work, after a
     * failure of the work, and after a failure to enter the tenant. A tenant that a {@see GuardedActivation} refuses was
     * never entered: nothing changes. When the return itself is refused — the work left a transaction open in the
     * database of its tenant — the unit of work ends in no tenant, never in the tenant of the work.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function within(TenantId $tenant, callable $work): mixed
    {
        $previous = $this->current;
        $this->assertCanEnter($tenant);

        try {
            $this->activateAll($tenant);

            return $this->scope instanceof TenantScope ? $this->scope->run($tenant, $work) : $work();
        } finally {
            $previous instanceof TenantId ? $this->returnTo($previous) : $this->leave();
        }
    }

    private function assertCanEnter(TenantId $tenant): void
    {
        foreach ($this->activations as $activation) {
            if ($activation instanceof GuardedActivation) {
                $activation->assertCanActivate($tenant);
            }
        }
    }

    private function activateAll(TenantId $tenant): void
    {
        $this->current = $tenant;

        try {
            foreach ($this->activations as $activation) {
                $activation->activate($tenant);
            }
        } catch (Throwable $throwable) {
            $this->current = null;
            $this->deactivateAll();

            throw $throwable;
        }
    }

    private function returnTo(TenantId $previous): void
    {
        try {
            $this->assertCanEnter($previous);
        } catch (Throwable $throwable) {
            $this->current = null;
            $this->deactivateAll();

            throw $throwable;
        }

        $this->activateAll($previous);
    }

    /**
     * Deactivates every activation; returns the first failure.
     */
    private function deactivateAll(): ?Throwable
    {
        $failure = null;

        foreach ($this->activations as $activation) {
            try {
                $activation->deactivate();
            } catch (Throwable $throwable) {
                $failure ??= $throwable;
            }
        }

        return $failure;
    }
}
