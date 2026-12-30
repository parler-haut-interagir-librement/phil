<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application;

use SensitiveParameter;

/**
 * The HMAC-SHA256 signatures of one usage: under a key derived by HKDF from the current secret, and checked under those
 * of the former secrets too, so that a change of secret does not end what was signed before it.
 *
 * @internal
 */
final readonly class SigningKeys
{
    /** How many former secrets are still accepted at most. */
    public const int MAX_PREVIOUS = 7;

    /** @var non-empty-list<string> the current key first */
    private array $keys;

    /**
     * @param list<string> $previousSecrets
     * @param string       $usage           no other usage of the same secret gives the same signature
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        #[SensitiveParameter]
        array $previousSecrets,
        string $usage,
    ) {
        $this->keys = array_map(static fn (string $secret): string => hash_hkdf('sha256', $secret, 32, $usage), [$secret, ...$previousSecrets]);
    }

    /**
     * @return string the 32 bytes of the signature, under the current key
     */
    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->keys[0], true);
    }

    /**
     * Whether the signature is that of the payload under one of the keys.
     *
     * @param callable(string): string $encode how the signature given was written from its bytes
     */
    public function accepts(string $payload, string $signature, callable $encode): bool
    {
        $accepted = false;

        // Every key is tried, so that the time taken does not tell which one signed.
        foreach ($this->keys as $key) {
            $accepted = hash_equals($encode(hash_hmac('sha256', $payload, $key, true)), $signature) || $accepted;
        }

        return $accepted;
    }
}
