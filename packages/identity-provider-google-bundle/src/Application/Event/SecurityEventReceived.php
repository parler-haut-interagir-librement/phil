<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application\Event;

use Phil\IdentityProviderGoogleBundle\Domain\Risc\SecurityEventType;

/**
 * A security event acted on, dispatched once per event of a token after the receiver did its part: the provider, the
 * type, the account its subject is linked to — null when it is linked to none, or the event names no subject —, the
 * reason it gives, the sessions closed, and the token's stable identifier, a hash of its issuer and identifier, the same
 * on every delivery: a delivery that failed halfway is acted on again, so a listener that must act once tells
 * deliveries apart by it and the type. Identifiers only: a listener reads the rest from its stores.
 */
final readonly class SecurityEventReceived
{
    public function __construct(
        public string $provider,
        public SecurityEventType $type,
        public ?string $accountId,
        public ?string $reason,
        public int $sessionsClosed,
        public string $tokenId,
    ) {
    }
}
