<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * The tax zone of a shipping address, which the core then taxes the order in. `Application\ConfiguredTaxZones` reads
 * the map of the bundle's configuration.
 */
interface TaxZones
{
    /**
     * The zone, or `null` to keep the one the channel started the order in.
     */
    public function zoneOf(ShippingAddress $address): ?string;
}
