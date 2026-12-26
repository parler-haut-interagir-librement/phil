<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;

/**
 * What became of one secret among several declared compromised. With a ring, its leaked keys no longer verify, even when
 * a listener then failed; without one, they still do, and the failure says why.
 */
final readonly class Compromise
{
    public function __construct(
        public string $secret,
        public ?KeyRing $ring,
        public ?SecretsRotationExceptionInterface $failure = null,
    ) {
    }

    /**
     * What failed, empty when nothing did.
     */
    public function reason(): string
    {
        return $this->failure?->getMessage() ?? '';
    }

    /**
     * @phpstan-assert-if-true !null $this->ring
     */
    public function done(): bool
    {
        return $this->ring instanceof KeyRing;
    }
}
