<?php

declare(strict_types=1);

namespace Phil\Shifts\Clearance;

use DateTimeImmutable;

/**
 * An attestation or a background check of a volunteer expires soon: the kind, `background-check` for the latter, and
 * the instant it expires. A listener reads the volunteer's address from the application, so none travels here.
 */
final readonly class ExpiryNotice
{
    public function __construct(
        public string $volunteer,
        public string $kind,
        public DateTimeImmutable $expiresAt,
    ) {
    }

    public function isBackgroundCheck(): bool
    {
        return Requirements::BACKGROUND_CHECK === $this->kind;
    }
}
