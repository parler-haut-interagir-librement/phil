<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\TaxZones;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;

/**
 * The tax zones of `phil_commerce_storefront.tax_zones`: a country and region (`CA-QC`) first, then the country alone
 * (`CA`); an address the map does not name keeps the channel's zone.
 */
final readonly class ConfiguredTaxZones implements TaxZones
{
    /**
     * @param array<string, string> $zones subdivision or country → tax zone
     */
    public function __construct(
        private array $zones = [],
    ) {
    }

    #[Override]
    public function zoneOf(ShippingAddress $address): ?string
    {
        return $this->zones[$address->subdivision()] ?? $this->zones[$address->country] ?? null;
    }
}
