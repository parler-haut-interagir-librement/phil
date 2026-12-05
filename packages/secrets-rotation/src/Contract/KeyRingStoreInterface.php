<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Contract;

use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Exception\StorageFailure;
use Phil\SecretsRotation\KeyRing;

/**
 * Where the key rings are kept.
 */
interface KeyRingStoreInterface
{
    /**
     * @throws StorageFailure
     */
    public function load(string $secret): ?KeyRing;

    /**
     * Saves a ring one revision past the one stored — revision 1 when none is —, atomically.
     *
     * @throws StaleKeyRing   when another process has saved the ring in between
     * @throws StorageFailure
     */
    public function save(KeyRing $ring): void;
}
