<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application;

use DateTimeImmutable;

/**
 * What the author of a content hidden for review reads: the reason most reports gave, and since when. Never who
 * reported, nor how many.
 */
final readonly class ReviewHold
{
    public function __construct(
        public string $reason,
        public DateTimeImmutable $since,
    ) {
    }
}
