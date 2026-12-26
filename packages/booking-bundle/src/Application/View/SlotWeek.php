<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\View;

/**
 * Seven days of free starts, on the resource's clock.
 */
final readonly class SlotWeek
{
    /**
     * @param int           $minutes  the length of the appointments
     * @param string        $timezone the IANA identifier of the resource's clock
     * @param list<SlotDay> $days     the days that have a free start
     * @param string        $first    the first day, `YYYY-MM-DD`
     * @param ?string       $previous the first day of the week before, null when it is past
     * @param ?string       $next     the first day of the week after, null past what the page shows
     */
    public function __construct(
        public int $minutes,
        public string $timezone,
        public array $days,
        public string $first,
        public ?string $previous,
        public ?string $next,
    ) {
    }
}
