<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Event;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * A reply from another server to a page or an object of the site, already read from its activity. Moderate it, and clean
 * its content, which is the HTML of a stranger, before showing it. One that is not `isPublic()` was written to its
 * readers alone: never show it on the page. A reply changed later arrives again, `updated`.
 */
final readonly class ReplyReceived
{
    public function __construct(
        public Note $reply,
        public Address $inReplyTo,
        public RemoteActor $author,
        public bool $updated,
    ) {
    }
}
