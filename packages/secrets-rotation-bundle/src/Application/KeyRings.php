<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application;

use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Rotator;

/**
 * The key rings of the inventory, for the bundles and services that sign, hash or encrypt with a secret: the first
 * material signs, all of them verify. What is already hashed or encrypted is read with `readingMaterials()`, which still
 * holds the compromised keys.
 *
 * The store is read at each call, so that a long-running worker sees a rotation without a restart. Reading never
 * writes: a ring that `phil:secrets-rotation:advance` has not initialized yet is an unknown secret, rather than a ring
 * created by whichever process asks first. A store that cannot be read throws its own `StorageFailure` or
 * `InvalidKeyRing`, runtime exceptions as an unknown secret is: a caller that has a fallback catches `RuntimeException`.
 */
final readonly class KeyRings
{
    public function __construct(
        private Rotator $rotator,
    ) {
    }

    /**
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function ring(string $secret): KeyRing
    {
        return $this->rotator->ring($secret);
    }

    /**
     * The materials of the verifying keys, the current one first: a framework's secret and its fallbacks. Without the
     * compromised keys, it neither decrypts nor finds everything that was written: see readingMaterials().
     *
     * @return non-empty-list<string>
     *
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function materials(string $secret): array
    {
        $materials = $this->ring($secret)->materials();

        // A ring always holds its current key, which verifies.
        \assert([] !== $materials);

        return $materials;
    }

    /**
     * The materials to decrypt, or to search a keyed lookup list, with: the current one first, then every other key that
     * ever wrote, compromised ones included. Never check a signature with them: one made with a leaked key would pass.
     *
     * @return non-empty-list<string>
     *
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function readingMaterials(string $secret): array
    {
        $materials = array_map(static fn (Key $key): string => $key->material(), $this->ring($secret)->lookupKeys());

        // A ring always holds its current key.
        \assert([] !== $materials);

        return $materials;
    }

    /**
     * The material the secret signs with now.
     *
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function current(string $secret): string
    {
        return $this->ring($secret)->current()->material();
    }
}
