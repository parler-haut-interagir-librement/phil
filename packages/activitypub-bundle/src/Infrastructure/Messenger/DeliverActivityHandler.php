<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Messenger;

use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Phil\ActivitypubBundle\Application\Delivery\DeliveryOutcome;
use Phil\ActivitypubBundle\Application\Delivery\ServerWatch;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Psr\Log\LoggerInterface;

/**
 * Delivers a message, and sends it back to its transport with a longer wait each time its server is silent: the waits are
 * the bundle's own, since the three quick retries Messenger makes by default would give up on a server that restarts.
 * After the last one, some four days later, the delivery is dropped. A text deleted or corrected since is not sent as it
 * was: see CurrentTexts.
 */
final readonly class DeliverActivityHandler
{
    /** The seconds before each new try: a minute, five, half an hour, two hours, six, twelve, then a day, three times. */
    public const array WAITS = [60, 300, 1800, 7200, 21_600, 43_200, 86_400, 86_400, 86_400];

    public function __construct(
        private Deliverer $deliverer,
        private ServerWatch $servers,
        private InstancePolicy $policy,
        private MessengerDeliveryQueue $queue,
        private CurrentTexts $texts,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(DeliverActivity $message): void
    {
        $delivery = new Delivery(Address::of($message->inbox, 'inbox'), Address::of($message->actor, 'actor'), $message->body, $message->servers);
        $host = $delivery->inbox->host;

        // The server may have been blocked, or found dead, since the message was queued.
        if (!$this->policy->allows($host) || !array_any($delivery->servers, $this->policy->allows(...)) || $this->servers->isDead($host)) {
            return;
        }

        $delivery = $this->texts->refresh($delivery);

        if (!$delivery instanceof Delivery) {
            return;
        }

        $outcome = $this->deliverer->deliver($delivery);

        if (DeliveryOutcome::SignerGone === $outcome) {
            return;
        }

        if (DeliveryOutcome::Retry !== $outcome) {
            $this->servers->answered($host);

            if (DeliveryOutcome::Abandoned === $outcome) {
                $this->logger?->info('An ActivityPub delivery was refused.', ['server' => $host]);
            }

            return;
        }

        $this->servers->silent($host);
        $wait = self::WAITS[$message->tries] ?? null;

        if (null === $wait) {
            $this->logger?->warning('An ActivityPub delivery was dropped after its last try.', ['server' => $host]);

            return;
        }

        // Up to a tenth more, so that the deliveries of one moment do not all come back together.
        $wait += random_int(0, intdiv($wait, 10));
        $this->queue->dispatch(new DeliverActivity($message->inbox, $message->actor, $delivery->body, $message->servers, $message->tries + 1), $wait);
    }
}
