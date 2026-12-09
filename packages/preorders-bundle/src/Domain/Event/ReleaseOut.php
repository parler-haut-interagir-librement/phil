<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The release came out; its pre-orders are billed in batches after it.
 */
final readonly class ReleaseOut
{
    public function __construct(
        public string $releaseKey,
        public DateTimeImmutable $at,
    ) {
    }
}
