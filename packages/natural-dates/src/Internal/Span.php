<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use DateTimeImmutable;
use Phil\NaturalDates\Precision;

/**
 * One side of a reading placed on the calendar: from its start to its end, excluded.
 *
 * @internal
 */
final readonly class Span
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public Precision $precision,
    ) {
    }
}
