<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * The embargo of a content is over and the content was not published: it is planned at once, and the application's
 * listener warns the team, each day until it is online, or its embargo moved or removed.
 */
final readonly class PublicationMissed
{
    /**
     * @param string|null $reviewer who answers for the content, when someone does
     */
    public function __construct(
        public Publication $publication,
        public ?string $reviewer,
        public DateTimeImmutable $visibleFrom,
    ) {
    }
}
