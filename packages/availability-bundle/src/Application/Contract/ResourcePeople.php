<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Contract;

/**
 * Which person a resource is: that person records its absences.
 */
interface ResourcePeople
{
    /**
     * The identifier of the person, or null when the resource is nobody's.
     */
    public function personOf(string $resourceId): ?string;

    /**
     * @return list<string> the identifiers of the resources a person is
     */
    public function resourcesOf(string $person): array;
}
