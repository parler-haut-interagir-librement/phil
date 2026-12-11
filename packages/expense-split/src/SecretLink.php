<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use SensitiveParameter;
use SodiumException;

/**
 * The secret of a link that opens a group to whoever holds it, without an account, as Spliit does: 256 random bits,
 * written in base64url for an address. The application keeps only `digest()`, so a leaked database opens no group,
 * and compares a link's secret with `matches()`, in constant time.
 */
final readonly class SecretLink
{
    private function __construct(
        #[SensitiveParameter]
        public string $token,
    ) {
    }

    public static function issue(): self
    {
        return new self(self::encode(random_bytes(32)));
    }

    /**
     * @throws InvalidGroup when the token is not one `issue()` gives
     */
    public static function fromToken(#[SensitiveParameter] string $token): self
    {
        try {
            $bytes = sodium_base642bin($token, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            $bytes = '';
        }

        // The last of the 43 characters carries two unused bits: only the one writing of 32 bytes is accepted.
        if (32 !== \strlen($bytes) || self::encode($bytes) !== $token) {
            throw InvalidGroup::because('the secret of the link is not 43 characters of base64url');
        }

        return new self($token);
    }

    /**
     * The SHA-256 of the token, in hexadecimal: what the application stores beside the group.
     */
    public function digest(): string
    {
        return hash('sha256', $this->token);
    }

    public function matches(string $digest): bool
    {
        return hash_equals($digest, $this->digest());
    }

    private static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
