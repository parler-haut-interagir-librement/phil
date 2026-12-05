<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use Phil\SecretsRotation\Contract\VerificationObserverInterface;
use Phil\SecretsRotation\Exception\InvalidConfiguration;

/**
 * HMAC over a key ring: signs under the current key, verifies under every verifying key in constant time — each key
 * computed and compared, without stopping at the first that agrees —, and gives the hashes of a value under every key
 * for a keyed lookup, `WHERE hash IN (…)`.
 */
final readonly class KeyRingHmac
{
    /** The algorithms accepted; MD5 and SHA-1 are refused. */
    public const array ALGORITHMS = ['sha256', 'sha384', 'sha512', 'sha512/256', 'sha3-256', 'sha3-384', 'sha3-512'];

    public function __construct(
        private KeyRing $ring,
        private string $algorithm = 'sha256',
        private ?VerificationObserverInterface $observer = null,
    ) {
        if (!\in_array($algorithm, self::ALGORITHMS, true)) {
            throw InvalidConfiguration::because(\sprintf('an HMAC of a key ring takes %s; got "%s"', implode(', ', self::ALGORITHMS), $algorithm));
        }
    }

    /**
     * The signature of a message under the current key, in lower-case hexadecimal.
     */
    public function sign(string $message): string
    {
        return hash_hmac($this->algorithm, $message, $this->ring->current()->material());
    }

    /**
     * Whether the signature is that of the message under a verifying key: the current one, the staged one, or a
     * previous one that was not compromised. The observer is told when it was a previous key.
     */
    public function verify(string $message, string $signature): bool
    {
        $matched = null;

        foreach ($this->ring->verifying() as $key) {
            $agrees = hash_equals(hash_hmac($this->algorithm, $message, $key->material()), $signature);
            $matched = $agrees && null === $matched ? $key : $matched;
        }

        if (null !== $matched && KeyState::Previous === $matched->state) {
            $this->observer?->verifiedUnderPrevious($this->ring->secret, $matched->version);
        }

        return null !== $matched;
    }

    /**
     * The hashes of a value under every key but the pending one, compromised ones included, current first: the list a
     * keyed lookup searches with `WHERE hash IN (…)`. Store a new value under sign(), the current key.
     *
     * @return list<string>
     */
    public function lookupHashes(string $value): array
    {
        return array_map(fn (Key $key): string => hash_hmac($this->algorithm, $value, $key->material()), $this->ring->lookupKeys());
    }
}
