<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Application\Contract;

use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;

/**
 * The subscriptions a price increase concerns. `Infrastructure\Doctrine\DoctrinePriceIncreaseRepository` is the
 * Doctrine adapter.
 */
interface PriceIncreaseRepository
{
    /**
     * @return list<Subscription> the subscriptions not ended whose current tier, or the tier changed to at the next
     *                            renewal, is the offer, oldest first
     */
    public function renewingAt(string $offerCode): array;

    /**
     * @return list<Subscription> the subscriptions not ended whose subscriber is still to be told of a price increase,
     *                            oldest first; at most `$limit`
     */
    public function awaitingPriceNotice(?int $limit = null): array;
}
