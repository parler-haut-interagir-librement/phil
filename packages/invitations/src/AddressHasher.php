<?php

declare(strict_types=1);

namespace Phil\Invitations;

use Phil\AccessLinks\TokenHasher;

/**
 * The keyed hash of an email address, under the keys of the link tokens: the store keeps it, never the address.
 *
 * The address is hashed apart from the tokens — behind a prefix with a NUL byte, which no token holds —, so that an
 * address hash never equals a token hash. As with the tokens, the first key hashes and every key finds.
 */
final readonly class AddressHasher
{
    private const string CONTEXT = "phil/invitations/address\0";

    public function __construct(private TokenHasher $hasher)
    {
    }

    public function hash(EmailAddress $address): string
    {
        return $this->hasher->hash(self::CONTEXT.$address->toString());
    }

    /**
     * @return non-empty-list<string>
     */
    public function candidates(EmailAddress $address): array
    {
        return $this->hasher->candidates(self::CONTEXT.$address->toString());
    }

    public function matches(string $hash, EmailAddress $address): bool
    {
        return $this->hasher->matches($hash, self::CONTEXT.$address->toString());
    }
}
