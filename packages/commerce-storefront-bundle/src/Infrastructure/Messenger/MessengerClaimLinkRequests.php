<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Messenger;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Dispatches a `SendClaimLink` to the message bus `claims.bus` names: the message holds the order's number and the
 * locale, so a queue it is routed to keeps no address, no name and no link.
 */
final readonly class MessengerClaimLinkRequests implements ClaimLinkRequests
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[Override]
    public function request(string $orderNumber, ?string $locale): void
    {
        $this->bus->dispatch(new SendClaimLink($orderNumber, $locale));
    }
}
