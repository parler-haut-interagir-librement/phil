<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;

/**
 * A server that no delivery reached: since when, and when it was last tried.
 */
final readonly class ServerFailure
{
    public function __construct(
        public DateTimeImmutable $since,
        public DateTimeImmutable $lastTry,
    ) {
    }
}
