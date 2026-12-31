<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Repository;

use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;

/**
 * Where the profiles of the resources are kept.
 */
interface ProfileRepository
{
    public function get(string $resource): ?ResourceProfile;

    /**
     * @return list<ResourceProfile> those linked to a person, whose identifier is compared byte by byte
     */
    public function linkedTo(string $person): array;

    public function save(ResourceProfile ...$profiles): void;
}
