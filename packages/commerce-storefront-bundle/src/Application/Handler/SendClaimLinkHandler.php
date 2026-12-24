<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Handler;

use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;

/**
 * Sends the claim link a `SendClaimLink` asks for: `GuestClaims` reads the order and its address, issues the one-time
 * link and hands the email to the `ClaimLinkSender`. An order that has a customer, has no address any more, or was
 * sent a link already gets nothing, so a message handled twice sends one link. A failure of the sender is thrown: the
 * retry of the message sends another link.
 */
final readonly class SendClaimLinkHandler
{
    public function __construct(
        private GuestClaims $claims,
    ) {
    }

    public function __invoke(SendClaimLink $message): void
    {
        $this->claims->send($message->orderNumber, $message->locale);
    }
}
