<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use Override;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Stringable;

/**
 * The electronic address a reminder goes to, and the key of its consent. The domain is lowercased, the local part kept
 * as given: RFC 5321 lets a server tell `Ann@` from `ann@`, so two spellings are two consents.
 */
final readonly class EmailAddress implements Stringable
{
    /** The longest address a mail path carries, in octets (RFC 5321, 4.5.3.1.3, less its angle brackets). */
    public const int MAX_LENGTH = 254;

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidAbandonedCart when the string is not one address, with no space around it
     */
    public static function fromString(string $address): self
    {
        if (\strlen($address) > self::MAX_LENGTH || false === filter_var($address, \FILTER_VALIDATE_EMAIL, \FILTER_FLAG_EMAIL_UNICODE)) {
            // The address itself stays out of the message: it would reach the logs.
            throw InvalidAbandonedCart::because(\sprintf('Not an email address of %d octets at most.', self::MAX_LENGTH));
        }

        $parts = explode('@', $address);
        $domain = array_pop($parts);

        return new self(implode('@', $parts).'@'.strtolower($domain));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
