<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use DateTimeImmutable;

/**
 * One stretch of time during which the author is at the event, its end excluded.
 */
final readonly class Hours
{
    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
    ) {
    }
}
