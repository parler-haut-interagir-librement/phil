<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Event;

use DateTimeImmutable;

/**
 * A secret was declared compromised: these versions never sign nor verify again, and another key signs at once.
 * Identifiers only, never material.
 */
final readonly class SecretCompromised
{
    /**
     * @param list<int> $compromised
     */
    public function __construct(
        public string $secret,
        public array $compromised,
        public int $current,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
