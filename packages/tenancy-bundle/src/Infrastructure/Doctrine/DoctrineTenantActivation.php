<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\TenancyBundle\Application\Contract\GuardedActivation;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Exception\UnwrittenTenantWork;
use Psr\Log\LoggerInterface;

/**
 * Sets the active tenant on the `phil_tenancy` filter of every entity manager that has it enabled. A manager
 * whose filter is disabled — cross-tenant work — is left alone.
 *
 * **The identity map follows the tenant.** Doctrine answers `find()`, a reference and a lazy association from its
 * identity map before any query, so the filter never sees them. When the tenant of a filtered manager changes —
 * another tenant entered, or the tenant left — the tenant-scoped entities it manages are detached: an entity loaded
 * for one tenant is never returned to another. An entity scheduled for insertion or deletion stays, so that its
 * write is not lost silently; `TenantWriteGuard` refuses to flush it under another tenant. Flush before switching
 * tenants, and load an entity again after `TenantContext::within()`.
 *
 * **So do the collections.** An entity every tenant shares stays managed, but its collections of tenant-scoped entities
 * are unloaded: the next read queries them for the new tenant. An association to a single tenant-scoped entity keeps
 * the one it holds, detached.
 *
 * **Work not written yet refuses the change.** Entering another tenant throws {@see UnwrittenTenantWork}, and changes
 * nothing, when such a collection has changed since the last flush, or when detaching would forget an insertion that
 * `cascade` reaches. Leaving the tenant cannot be refused: that work is dropped, and a warning names it.
 *
 * Leaving the tenant enables the filter afresh on every entity manager that knows it, a manager whose filter was
 * disabled for cross-tenant work included: Doctrine builds a new instance, which carries no tenant and matches no
 * tenant-scoped row, so that the next unit of work of a long-running worker never starts unfiltered. Without Doctrine
 * there is nothing to activate.
 */
final readonly class DoctrineTenantActivation implements GuardedActivation
{
    private TenantScopedState $state;

    public function __construct(
        private ?ManagerRegistry $doctrine = null,
        private ?LoggerInterface $logger = null,
    ) {
        $this->state = new TenantScopedState();
    }

    /**
     * @throws UnwrittenTenantWork when a manager holds work of its tenant that the change would lose
     */
    #[Override]
    public function assertCanActivate(TenantId $tenant): void
    {
        foreach ($this->filteredManagers() as $manager => $filter) {
            if ($filter->tenant() === $tenant->value) {
                continue;
            }

            foreach ($this->state->unwritten($manager) as $refusal) {
                throw $refusal;
            }
        }
    }

    #[Override]
    public function activate(TenantId $tenant): void
    {
        foreach ($this->filteredManagers() as $manager => $filter) {
            if ($filter->tenant() !== $tenant->value) {
                $this->state->release($manager);
            }

            $filter->activate($tenant);
        }
    }

    #[Override]
    public function deactivate(): void
    {
        try {
            foreach ($this->filteredManagers() as $manager => $filter) {
                if (null !== $filter->tenant()) {
                    foreach ($this->state->unwritten($manager) as $lost) {
                        $this->logger?->warning('Work of the tenant left was not written: {work}', ['work' => $lost->getMessage()]);
                    }

                    $this->state->release($manager);
                }
            }
        } finally {
            $this->closeFilters();
        }
    }

    private function closeFilters(): void
    {
        foreach ($this->managers() as $manager) {
            if (null === $manager->getConfiguration()->getFilterClassName(ActiveTenantFilter::NAME)) {
                continue;
            }

            if ($manager->getFilters()->isEnabled(ActiveTenantFilter::NAME)) {
                $manager->getFilters()->disable(ActiveTenantFilter::NAME);
            }

            $manager->getFilters()->enable(ActiveTenantFilter::NAME);
        }
    }

    /**
     * @return iterable<EntityManagerInterface, ActiveTenantFilter>
     */
    private function filteredManagers(): iterable
    {
        foreach ($this->managers() as $manager) {
            if ($manager->getFilters()->isEnabled(ActiveTenantFilter::NAME)) {
                $filter = $manager->getFilters()->getFilter(ActiveTenantFilter::NAME);
                \assert($filter instanceof ActiveTenantFilter);

                yield $manager => $filter;
            }
        }
    }

    /**
     * @return iterable<EntityManagerInterface>
     */
    private function managers(): iterable
    {
        foreach ($this->doctrine?->getManagers() ?? [] as $manager) {
            if ($manager instanceof EntityManagerInterface) {
                yield $manager;
            }
        }
    }
}
