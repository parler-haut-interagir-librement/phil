<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

/**
 * What a run published: items alone and batches count for one each.
 */
final readonly class RunReport
{
    /**
     * @param bool $stopped whether the run stopped early, a failure having closed the entity manager
     */
    public function __construct(
        public int $published = 0,
        public int $failed = 0,
        public bool $stopped = false,
    ) {
    }
}
