<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

/**
 * The code a member card carries, in its QR code and its address: 128 random bits in lowercase hexadecimal, which no
 * one guesses and which tells nothing about the member.
 */
final readonly class CardCode
{
    public const string PATTERN = '[0-9a-f]{32}';

    private function __construct(
        public string $value,
    ) {
    }

    public static function generate(): self
    {
        return new self(sodium_bin2hex(random_bytes(16)));
    }

    /**
     * The code read from a scanned address; `null` for anything that is not one.
     */
    public static function read(string $value): ?self
    {
        return 1 === preg_match('/^'.self::PATTERN.'$/D', $value) ? new self($value) : null;
    }
}
