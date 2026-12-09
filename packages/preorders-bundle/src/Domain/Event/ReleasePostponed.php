<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The estimated date of the release moved: the application tells its buyers, who may withdraw.
 */
final readonly class ReleasePostponed
{
    public function __construct(
        public string $releaseKey,
        public DateTimeImmutable $previous,
        public DateTimeImmutable $expectedOn,
    ) {
    }
}
