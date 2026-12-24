<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Subscription;

use DateInterval;
use DateTimeImmutable;
use Phil\InventoryAlerts\Contract\SellableSkus;
use Phil\InventoryAlerts\Contract\SubscriberNotifier;
use Phil\InventoryAlerts\Contract\SubscriptionStore;
use Phil\InventoryAlerts\Exception\InvalidInput;
use Phil\InventoryAlerts\Internal\Check;
use Throwable;

/**
 * Sends the back-in-stock and price-drop alerts by waves, in the order of subscription, and ends each subscription
 * once its alert is sent. It reserves the subscriptions of a wave before sending it, so that two requests at once never
 * tell anyone twice. It keeps no state of its own.
 *
 * Given the catalogue's SellableSkus, it tells nobody about a SKU that is not on sale: the subscriptions stay active,
 * and the application calls again once the SKU is offered.
 */
final readonly class SubscriberAlerts
{
    /**
     * @param int $reservationSeconds how long a wave's subscriptions are kept for the request that sends it, from 1 second
     *                                to a day: longer than the notifier takes, and how long the wave waits before it is
     *                                sent again when that request is killed
     */
    public function __construct(
        private SubscriptionStore $store,
        private SubscriberNotifier $notifier,
        private WavePolicy $policy = new WavePolicy(),
        private ?SellableSkus $sellable = null,
        private int $reservationSeconds = 600,
    ) {
        if ($reservationSeconds < 1 || $reservationSeconds > 86_400) {
            throw InvalidInput::because('reservation of a wave', 'must be from 1 to 86,400 seconds');
        }
    }

    /**
     * Tells the next wave of subscribers that a SKU is back in stock, sized by the units available. The application
     * calls it again later — after the first buyers had their chance — while units remain and the wave was full.
     *
     * @return Wave|null the wave sent, or null when no unit is available, the SKU is not on sale, nobody waits or
     *                   another request is telling those who do
     */
    public function restocked(string $sku, int $available, DateTimeImmutable $at): ?Wave
    {
        Check::code('SKU', $sku);
        $size = $this->policy->sizeFor($available);

        return $size < 1 ? null : $this->send(SubscriptionKind::BackInStock, $sku, $size, $at, null);
    }

    /**
     * Tells the subscribers whose threshold a new price is at or below, up to the maximum of a wave. The application
     * calls it again at once while the wave was full.
     *
     * @return Wave|null the wave sent, or null when the SKU is not on sale, nobody waits for this price or another
     *                   request is telling those who do
     */
    public function priceChanged(string $sku, Price $price, DateTimeImmutable $at): ?Wave
    {
        Check::code('SKU', $sku);

        return $this->send(SubscriptionKind::PriceDrop, $sku, $this->policy->maximum, $at, $price);
    }

    private function send(SubscriptionKind $kind, string $sku, int $size, DateTimeImmutable $at, ?Price $price): ?Wave
    {
        if ($this->sellable instanceof SellableSkus && !$this->sellable->isSellable($sku)) {
            return null;
        }

        $subscriptions = [];

        foreach ($this->store->active($kind, $sku, $size, $price) as $subscription) {
            if ($this->accepts($subscription, $kind, $sku, $price)) {
                $subscriptions[] = $subscription;
            }
        }

        usort($subscriptions, static fn (Subscription $a, Subscription $b): int => [$a->subscribedAt, $a->id] <=> [$b->subscribedAt, $b->id]);
        $subscriptions = \array_slice($subscriptions, 0, $size);

        if ([] === $subscriptions) {
            return null;
        }

        // Said of the selection, not of what is reserved: others may wait behind a wave another request shares.
        $full = \count($subscriptions) === $size;
        $reserved = array_flip($this->store->reserve(
            array_map(static fn (Subscription $subscription): string => $subscription->id, $subscriptions),
            $at,
            $at->add(new DateInterval('PT'.$this->reservationSeconds.'S')),
        ));
        $subscriptions = array_values(array_filter($subscriptions, static fn (Subscription $subscription): bool => isset($reserved[$subscription->id])));

        if ([] === $subscriptions) {
            return null;
        }

        $wave = new Wave($kind, $sku, $subscriptions, $full, $price);

        try {
            $this->notifier->notify($wave);
        } catch (Throwable $throwable) {
            $this->store->release($wave->subscriptionIds());

            throw $throwable;
        }

        $this->store->markNotified($wave->subscriptionIds(), $at);

        return $wave;
    }

    /**
     * Whether a subscription the store returned belongs in the wave: the library checks again what the store
     * filtered, and sorts again what it ordered.
     */
    private function accepts(Subscription $subscription, SubscriptionKind $kind, string $sku, ?Price $price): bool
    {
        if (!$subscription->isActive() || $subscription->kind !== $kind || $subscription->sku !== $sku) {
            return false;
        }

        return !$price instanceof Price || ($subscription->threshold instanceof Price && $price->isAtOrBelow($subscription->threshold));
    }
}
