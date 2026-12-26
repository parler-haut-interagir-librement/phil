<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Repository;

use Phil\BookingBundle\Domain\Model\SessionPackage;

/**
 * Where the packages of sessions are kept.
 */
interface SessionPackageRepository
{
    public function get(string $id): ?SessionPackage;

    public function byReference(string $reference): ?SessionPackage;

    /**
     * @return list<SessionPackage> the oldest first, the order in which they are spent
     */
    public function of(string $holder): array;
}
