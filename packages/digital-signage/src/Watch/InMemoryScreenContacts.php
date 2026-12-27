<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

use DateTimeImmutable;
use Override;

/**
 * The contacts in memory, for tests and for a single process that both serves the screens and watches them. It is
 * lost when the process ends.
 */
final class InMemoryScreenContacts implements ScreenContacts
{
    /** @var array<string, DateTimeImmutable> */
    private array $last = [];

    /** @var array<string, string> the last contact before the silence last told, by screen */
    private array $claimed = [];

    #[Override]
    public function record(string $screen, DateTimeImmutable $at): void
    {
        $this->last[$screen] = max($at, $this->last[$screen] ?? $at);
    }

    #[Override]
    public function last(string $screen): ?DateTimeImmutable
    {
        return $this->last[$screen] ?? null;
    }

    #[Override]
    public function claimAlert(string $screen, DateTimeImmutable $since): bool
    {
        // As text: two objects of the same instant are never identical.
        $instant = $since->format('U.u');

        if ($this->last($screen)?->format('U.u') !== $instant || ($this->claimed[$screen] ?? null) === $instant) {
            return false;
        }

        $this->claimed[$screen] = $instant;

        return true;
    }
}
