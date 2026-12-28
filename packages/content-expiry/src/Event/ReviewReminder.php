<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * A verification lapses soon, or has lapsed: the application's listener writes to the reviewer. An exception thrown by a
 * listener makes the reminder due again at the next run, up to five times by default.
 */
final readonly class ReviewReminder
{
    /**
     * @param string|null $reviewer `null` when nobody answers for the content: the application chooses whom to tell
     */
    public function __construct(
        public Publication $publication,
        public ?string $reviewer,
        public DateTimeImmutable $dueAt,
        public bool $isOverdue,
    ) {
    }
}
