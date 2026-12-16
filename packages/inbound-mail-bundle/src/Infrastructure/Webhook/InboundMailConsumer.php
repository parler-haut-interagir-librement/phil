<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use Override;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * Processes the messages the webhooks kept — a relay's, Postmark's, Mailgun's, SES's —, by their key, in the request
 * or in a worker as the application routes the Webhook component's messages. Every other event is passed over.
 */
final readonly class InboundMailConsumer implements ConsumerInterface
{
    public function __construct(
        private InboundMailReceiver $receiver,
    ) {
    }

    #[Override]
    public function consume(RemoteEvent $event): void
    {
        if (KeptEvent::RECEIVED === $event->getName()) {
            $this->receiver->process($event->getId());
        }
    }
}
