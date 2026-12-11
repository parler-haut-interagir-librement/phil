<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\WebmentionBundle\Domain\Mention;

/**
 * A shown mention with the shown replies that answer it, each with its own, the oldest received first.
 */
final readonly class MentionThread
{
    /**
     * @param list<self> $replies
     */
    public function __construct(
        public Mention $mention,
        public array $replies = [],
    ) {
    }
}
