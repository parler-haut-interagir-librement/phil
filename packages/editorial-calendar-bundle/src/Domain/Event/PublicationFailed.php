<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Throwable;

/**
 * An item or a batch due was not published: nothing of it was. It is tried again at the next run, unless `last`.
 */
final readonly class PublicationFailed
{
    /**
     * @param string $id    the identifier of the item, or of the batch
     * @param bool   $batch whether it is a batch
     * @param bool   $last  whether its attempts are spent: a person must change it for it to be tried again
     */
    public function __construct(
        public string $id,
        public bool $batch,
        public bool $last,
        public Throwable $cause,
    ) {
    }
}
