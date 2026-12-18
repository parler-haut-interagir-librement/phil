<?php

declare(strict_types=1);

namespace Phil\OpenData;

use DateTimeImmutable;
use Phil\OpenData\Contract\AnonymizationStatuses;

/**
 * Statuses set by hand, for tests and scripts; an identifier never set is unknown.
 */
final class InMemoryAnonymizationStatuses implements AnonymizationStatuses
{
    /** @var array<string, AnonymizationStatus> */
    private array $statuses = [];

    public function set(string $anonymizationId, AnonymizationStatus $status): void
    {
        $this->statuses[$anonymizationId] = $status;
    }

    public function statusOf(string $anonymizationId, DateTimeImmutable $today): AnonymizationStatus
    {
        return $this->statuses[$anonymizationId] ?? AnonymizationStatus::Unknown;
    }
}
