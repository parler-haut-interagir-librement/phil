<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Contract;

/**
 * The person signed in.
 */
interface CurrentPerson
{
    /**
     * Their identifier, the one `ResourcePeople` links to resources, or null when nobody is.
     */
    public function current(): ?string;
}
