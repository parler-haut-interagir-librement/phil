<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

/**
 * A text parsed: one expression, or the two sides of an interval; the second side shares the day of the first when
 * it names none of its own, "samedi de 22 h à 2 h".
 *
 * @internal
 */
final readonly class Phrase
{
    public function __construct(
        public Expression $start,
        public ?Expression $end,
        public bool $endSharesDay,
    ) {
    }
}
