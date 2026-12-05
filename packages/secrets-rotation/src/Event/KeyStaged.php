<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Event;

use DateTimeImmutable;

/**
 * A key was staged: it now verifies everywhere. Identifiers only, never material.
 */
final readonly class KeyStaged
{
    public function __construct(
        public string $secret,
        public int $version,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
