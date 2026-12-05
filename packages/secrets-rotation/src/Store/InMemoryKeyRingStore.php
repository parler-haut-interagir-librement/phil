<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Store;

use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\KeyRing;

/**
 * The key rings in memory, for tests and for a process that rebuilds them itself.
 */
final class InMemoryKeyRingStore implements KeyRingStoreInterface
{
    /** @var array<string, KeyRing> */
    private array $rings = [];

    public function load(string $secret): ?KeyRing
    {
        return $this->rings[$secret] ?? null;
    }

    public function save(KeyRing $ring): void
    {
        $stored = $this->rings[$ring->secret] ?? null;

        if (($stored->revision ?? 0) !== $ring->revision - 1) {
            throw StaleKeyRing::at($ring->secret, $ring->revision - 1, $stored?->revision);
        }

        $this->rings[$ring->secret] = $ring;
    }
}
