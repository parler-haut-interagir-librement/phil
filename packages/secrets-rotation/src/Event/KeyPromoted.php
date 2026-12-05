<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Event;

use DateTimeImmutable;

/**
 * A staged key became the one that signs; the key it replaced is now previous. Identifiers only, never material.
 */
final readonly class KeyPromoted
{
    public function __construct(
        public string $secret,
        public int $version,
        public int $replaced,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
