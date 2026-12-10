<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * The one reminder of a cart, for the sender to write and send: the address, the order to read the lines from, the
 * token of the link that reopens the cart without signing in, the token of the unsubscribe link every commercial
 * message carries, who sends it, and the language the customer chose, `null` when they chose none. The tokens are
 * shown here only; the store keeps their hashes.
 */
final readonly class Reminder
{
    public function __construct(
        public string $orderNumber,
        public EmailAddress $address,
        #[SensitiveParameter]
        public string $reopenToken,
        public DateTimeImmutable $reopenUntil,
        #[SensitiveParameter]
        public string $unsubscribeToken,
        public DateTimeImmutable $unsubscribeUntil,
        public SenderIdentity $sender,
        public ?CustomerLanguage $language = null,
    ) {
    }
}
