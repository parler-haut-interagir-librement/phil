<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Functional\App;

use Phil\ActivitypubBundle\Application\Event\ReplyReceived;

/**
 * The moderation queue of a site.
 */
final class ReceivedReplies
{
    /** @var list<ReplyReceived> */
    public private(set) array $replies = [];

    public function __invoke(ReplyReceived $reply): void
    {
        $this->replies[] = $reply;
    }
}
