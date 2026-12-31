<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Event;

/**
 * A feed of holidays could not be read: the last holidays read are kept. Its address is not here.
 */
final readonly class HolidayFeedFailed
{
    /**
     * @param int $failures the failures in a row
     */
    public function __construct(
        public string $feedId,
        public int $failures,
    ) {
    }
}
