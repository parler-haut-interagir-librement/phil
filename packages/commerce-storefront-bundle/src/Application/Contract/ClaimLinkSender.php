<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use SensitiveParameter;

/**
 * Sends a claim link to the address of the order. `Infrastructure\Mailer\MailerClaimLinkSender` sends it through a
 * Symfony Mailer transport. It runs where the `SendClaimLink` message is handled: an implementation sends at once,
 * and never queues the address or the link.
 */
interface ClaimLinkSender
{
    public function send(EmailAddress $to, #[SensitiveParameter] string $url, string $orderNumber, ?string $locale): void;
}
