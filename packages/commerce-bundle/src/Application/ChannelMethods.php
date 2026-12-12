<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Repository\ChannelRepository;

/**
 * The payment and delivery methods an order's channel allows, among the store's. An order without a channel, or of a
 * channel no longer stored, is held to the store's methods alone.
 */
final readonly class ChannelMethods
{
    public function __construct(
        private ChannelRepository $channels,
    ) {
    }

    public function acceptsPayment(?string $channel, string $method): bool
    {
        return $this->channel($channel)?->acceptsPaymentBy($method) ?? true;
    }

    public function offersDelivery(?string $channel, string $method): bool
    {
        return $this->channel($channel)?->deliversBy($method) ?? true;
    }

    private function channel(?string $code): ?Channel
    {
        return null === $code ? null : $this->channels->find($code);
    }
}
