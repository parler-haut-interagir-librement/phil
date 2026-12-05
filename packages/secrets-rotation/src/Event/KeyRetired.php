<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Event;

use DateTimeImmutable;

/**
 * A previous key left its ring. Identifiers only, never material.
 */
final readonly class KeyRetired
{
    public function __construct(
        public string $secret,
        public int $version,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
