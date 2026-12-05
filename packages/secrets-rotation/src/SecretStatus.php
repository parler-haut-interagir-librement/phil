<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateTimeImmutable;

/**
 * Where one secret stands, for an alert on a secret too old: the age of its current key, whether a rotation is due or
 * overdue, the rotation in flight, the next retirement, the compromised keys kept.
 */
final readonly class SecretStatus
{
    public function __construct(
        public string $secret,
        public string $impact,
        public bool $initialized,
        public ?int $currentVersion = null,
        public ?DateTimeImmutable $currentSince = null,
        public ?int $ageInSeconds = null,
        public ?DateTimeImmutable $dueAt = null,
        public bool $due = false,
        public bool $overdue = false,
        public ?KeyState $inFlight = null,
        public ?DateTimeImmutable $inFlightSince = null,
        public ?DateTimeImmutable $nextRetirementAt = null,
        public int $compromisedKeys = 0,
        public int $keys = 0,
    ) {
    }
}
