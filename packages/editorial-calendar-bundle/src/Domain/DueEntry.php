<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain;

use DateTimeImmutable;

/**
 * An item alone, or a batch, whose moment has come.
 */
final readonly class DueEntry
{
    public function __construct(
        public string $id,
        public bool $batch,
        public DateTimeImmutable $at,
        public int $attempts,
    ) {
    }
}
