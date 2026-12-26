<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Delivery;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Contract\Transport;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Signature\DoubleKnock;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;

/**
 * Signs a delivery with the key of its actor and posts it to its inbox.
 */
final readonly class Deliverer
{
    /** The refusals that may pass: the server timed out the request, or asks to slow down. */
    private const array TRANSIENT = [408, 429];

    public function __construct(
        private LocalActors $actors,
        private DoubleKnock $knock,
        private Transport $transport,
    ) {
    }

    public function deliver(Delivery $delivery): DeliveryOutcome
    {
        $actor = $this->actors->byId($delivery->actor);

        if (!$actor instanceof LocalActor) {
            return DeliveryOutcome::SignerGone;
        }

        try {
            $status = $this->knock->send(
                $actor,
                'POST',
                $delivery->inbox,
                $delivery->body,
                fn (array $headers): int => $this->transport->post($delivery->inbox, [...$headers, 'Content-Type' => 'application/activity+json'], $delivery->body),
            );
        } catch (RemoteUnreachable) {
            return DeliveryOutcome::Retry;
        }

        return match (true) {
            $status >= 200 && $status < 300 => DeliveryOutcome::Delivered,
            $status >= 500 || \in_array($status, self::TRANSIENT, true) => DeliveryOutcome::Retry,
            default => DeliveryOutcome::Abandoned,
        };
    }
}
