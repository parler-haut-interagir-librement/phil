<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Benchmark;

use DateTimeImmutable;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingDocument;
use Phil\SecretsRotation\KeyRingHmac;

/**
 * The work of a request on a full ring of 32 keys: a signature under the current key, a verification under the current
 * key and under the oldest — the same time, since every key is computed —, the 32 hashes of a keyed lookup, and the
 * reading of the stored document.
 *
 * @Groups({"secrets-rotation"})
 */
final readonly class KeyRingBench
{
    private KeyRingHmac $hmac;

    private string $document;

    private string $underCurrent;

    private string $underOldest;

    public function __construct()
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00.000000+00:00');
        $keys = [Key::current(32, random_bytes(32), $at)];

        for ($version = 1; $version < 32; ++$version) {
            $keys[] = Key::current($version, random_bytes(32), $at)->demoted($at);
        }

        $ring = new KeyRing('app', 1, $keys);
        $this->hmac = new KeyRingHmac($ring);
        $this->document = KeyRingDocument::encode($ring);
        $this->underCurrent = hash_hmac('sha256', 'session-id', $ring->current()->material());
        $this->underOldest = hash_hmac('sha256', 'session-id', $ring->get(1)?->material() ?? '');
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchSign(): void
    {
        $this->hmac->sign('session-id');
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchVerifyUnderTheCurrentKey(): void
    {
        $this->hmac->verify('session-id', $this->underCurrent);
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchVerifyUnderTheOldestKey(): void
    {
        $this->hmac->verify('session-id', $this->underOldest);
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchLookupHashes(): void
    {
        $this->hmac->lookupHashes('pseudonym');
    }

    /**
     * @Revs(200)
     *
     * @Iterations(5)
     */
    public function benchDecodeTheDocument(): void
    {
        KeyRingDocument::decode($this->document);
    }
}
