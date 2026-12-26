<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Event;

use Phil\EditorialCalendar\PublicationBatch;

/**
 * Every item of a batch was published, in one go.
 */
final readonly class BatchPublished
{
    public function __construct(
        public PublicationBatch $batch,
    ) {
    }
}
