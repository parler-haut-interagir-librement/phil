<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Messenger;

use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * Hands the deliveries to a Messenger transport, best one of its own: a slow server then holds neither the request that
 * published nor the other messages of the site.
 */
final readonly class MessengerDeliveryQueue implements DeliveryQueue
{
    public function __construct(
        private MessageBusInterface $bus,
        private string $transport,
    ) {
    }

    public function enqueue(Delivery $delivery): void
    {
        $this->dispatch(new DeliverActivity($delivery->inbox->value, $delivery->actor->value, $delivery->body, $delivery->servers));
    }

    /**
     * @param ?positive-int $delay in seconds
     */
    public function dispatch(DeliverActivity $message, ?int $delay = null): void
    {
        $stamps = [new TransportNamesStamp([$this->transport])];

        if (null !== $delay) {
            $stamps[] = new DelayStamp($delay * 1000);
        }

        $this->bus->dispatch($message, $stamps);
    }
}
