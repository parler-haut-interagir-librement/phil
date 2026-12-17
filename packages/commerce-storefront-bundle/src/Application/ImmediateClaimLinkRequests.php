<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Handler\SendClaimLinkHandler;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;

/**
 * Sends the claim link during the request, by the handler a worker would run: the default when `claims.bus` names no
 * message bus.
 */
final readonly class ImmediateClaimLinkRequests implements ClaimLinkRequests
{
    public function __construct(
        private SendClaimLinkHandler $handler,
    ) {
    }

    #[Override]
    public function request(string $orderNumber, ?string $locale): void
    {
        ($this->handler)(new SendClaimLink($orderNumber, $locale));
    }
}
