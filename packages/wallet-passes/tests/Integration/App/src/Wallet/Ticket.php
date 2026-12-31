<?php

declare(strict_types=1);

namespace App\Wallet;

use DateTimeImmutable;

/**
 * What the application of the example already has: its tickets.
 */
final class Ticket
{
    public function __construct(
        public readonly string $event,
        public readonly string $code,
        public DateTimeImmutable $startsAt,
        public bool $isCancelled = false,
    ) {
    }
}
