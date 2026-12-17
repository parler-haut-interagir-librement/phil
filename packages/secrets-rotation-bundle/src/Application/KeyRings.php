<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application;

use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Rotator;

/**
 * The key rings of the inventory, for the bundles and services that sign, hash or encrypt with a secret: the first
 * material signs, all of them verify.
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
     * The materials of the verifying keys, the current one first: a framework's secret and its fallbacks.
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
     * The material the secret signs with now.
     *
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function current(string $secret): string
    {
        return $this->ring($secret)->current()->material();
    }
}
