<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Event;

use Phil\WebmentionBundle\Domain\Mention;

/**
 * A mention is now shown beside its target: approved by the policy at its verification, or by a moderator.
 */
final readonly class MentionShown
{
    public function __construct(
        public Mention $mention,
    ) {
    }
}
