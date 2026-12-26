<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;

final class InMemoryOffers implements OfferRepository
{
    /** @var array<string, Offer> */
    public array $offers = [];

    #[Override]
    public function find(string $code): ?Offer
    {
        return $this->offers[$code] ?? null;
    }

    #[Override]
    public function findByCodes(array $codes): array
    {
        return array_intersect_key($this->offers, array_flip($codes));
    }

    #[Override]
    public function family(string $family): array
    {
        return array_values(array_filter($this->offers, static fn (Offer $offer): bool => $offer->family === $family));
    }

    #[Override]
    public function add(Offer $offer): void
    {
        $this->offers[$offer->code] = $offer;
    }
}
