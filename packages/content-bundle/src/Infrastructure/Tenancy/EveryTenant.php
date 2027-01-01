<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Tenancy;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads the contents of every tenant at once, for the work that belongs to none: rebuilding an index, or naming the
 * tenant of a content in a worker. The Doctrine filter of `phil/tenancy-bundle` is suspended for the time of the read,
 * and keeps its tenant.
 */
final readonly class EveryTenant
{
    /**
     * `ActiveTenantFilter::NAME`, written out: the class is missing without `phil/tenancy-bundle`.
     */
    private const string FILTER = 'phil_tenancy';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $read
     *
     * @return T
     */
    public function read(callable $read): mixed
    {
        $filters = $this->entityManager->getFilters();

        if (!$filters->isEnabled(self::FILTER)) {
            return $read();
        }

        $filters->suspend(self::FILTER);

        try {
            return $read();
        } finally {
            $filters->restore(self::FILTER);
        }
    }
}
