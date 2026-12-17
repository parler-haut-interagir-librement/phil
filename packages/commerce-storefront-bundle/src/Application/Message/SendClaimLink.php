<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Message;

/**
 * Asks for the claim link of a guest's order. It carries identifiers only — the order's number and the buyer's locale,
 * never the address, the name or the link —: the worker reads the order's address from the store, issues the link and
 * writes the email when it handles the message.
 */
final readonly class SendClaimLink
{
    public function __construct(
        public string $orderNumber,
        public ?string $locale = null,
    ) {
    }
}
