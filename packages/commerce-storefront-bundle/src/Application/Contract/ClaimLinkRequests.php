<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

/**
 * Where the request for a claim link goes. `Application\ImmediateClaimLinkRequests` sends the link during the request;
 * `Infrastructure\Messenger\MessengerClaimLinkRequests` dispatches a `SendClaimLink`, which carries identifiers only, to
 * the message bus that `claims.bus` names.
 */
interface ClaimLinkRequests
{
    public function request(string $orderNumber, ?string $locale): void;
}
