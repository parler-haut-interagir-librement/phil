<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Event;

/**
 * A question has answers and none accepted after the delay: its author may be reminded, once. Identifiers only.
 */
final readonly class AcceptanceReminderDue
{
    public function __construct(
        public string $questionId,
        public string $author,
    ) {
    }
}
