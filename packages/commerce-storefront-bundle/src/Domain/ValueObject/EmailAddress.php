<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\ValueObject;

use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;

/**
 * The address an order's messages go to, trimmed, at most 254 characters, of the form PHP's filter accepts. Its
 * `__toString()` is never called by a log: the value object is passed as such and read by its property.
 */
final readonly class EmailAddress
{
    public const int MAX_LENGTH = 254;

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws StorefrontRefused when it is not an address
     */
    public static function of(string $value): self
    {
        $value = trim($value);

        if (\strlen($value) > self::MAX_LENGTH || false === filter_var($value, \FILTER_VALIDATE_EMAIL)) {
            throw StorefrontRefused::because('An email address is of the form name@domain, at most 254 characters.');
        }

        return new self($value);
    }
}
