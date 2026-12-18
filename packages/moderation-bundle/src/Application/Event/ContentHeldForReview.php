<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application\Event;

use Phil\ModerationBundle\Domain\ValueObject\Report;

/**
 * Enough members reported a content that it is hidden until the moderation reviews it.
 */
final readonly class ContentHeldForReview
{
    public function __construct(
        public Report $report,
    ) {
    }
}
