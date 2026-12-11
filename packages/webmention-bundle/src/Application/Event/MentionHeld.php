<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Event;

use Phil\WebmentionBundle\Domain\Mention;

/**
 * A mention now waits for a moderator: its source is unknown, and its verification found the link.
 */
final readonly class MentionHeld
{
    public function __construct(
        public Mention $mention,
    ) {
    }
}
