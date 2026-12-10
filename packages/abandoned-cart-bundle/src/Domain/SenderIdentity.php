<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;

/**
 * Who sends the reminders, as every commercial electronic message must say under CASL (s. 6(2)) and its regulations:
 * the name the store does business under, its mailing address, and a telephone number, an email address or a web
 * address to reach it. The sender gives it to each reminder; the message shows it.
 */
final readonly class SenderIdentity
{
    private const int MAX_LENGTH = 500;

    public function __construct(
        public string $name,
        public string $mailingAddress,
        public string $contact,
    ) {
        foreach (['name' => $name, 'mailing address' => $mailingAddress, 'contact' => $contact] as $part => $value) {
            if ('' === trim($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > self::MAX_LENGTH) {
                throw InvalidAbandonedCart::because(\sprintf('The %s of the sender is UTF-8 text of 1 to %d characters.', $part, self::MAX_LENGTH));
            }
        }
    }
}
