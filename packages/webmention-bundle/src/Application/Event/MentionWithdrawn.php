<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Event;

use Phil\WebmentionBundle\Domain\Mention;

/**
 * A mention shown until now is no longer: refused by a moderator, gone with its page, or erased. The mention is as it
 * was last shown.
 */
final readonly class MentionWithdrawn
{
    public function __construct(
        public Mention $mention,
    ) {
    }
}
