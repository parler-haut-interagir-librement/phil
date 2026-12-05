<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Event;

use DateTimeImmutable;

/**
 * A key was created, pending until it is placed. Identifiers only, never material.
 */
final readonly class KeyCreated
{
    public function __construct(
        public string $secret,
        public int $version,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
