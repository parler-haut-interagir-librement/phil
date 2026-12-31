<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application\Contract;

/**
 * Who the renters are, as the application knows them. The bundle keeps their identifier only.
 */
interface Renters
{
    /**
     * The identifier of the person of the current request, null when nobody is signed in.
     */
    public function current(): ?string;

    /**
     * The name to show at the counter; null to show the identifier.
     */
    public function label(string $holder): ?string;
}
