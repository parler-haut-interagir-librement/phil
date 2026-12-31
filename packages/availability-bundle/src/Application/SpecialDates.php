<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\AvailabilityException;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;

/**
 * Gives days hours of their own, in place of those of the week and of a holiday. Reservations already made on these days
 * stay as they are.
 */
final readonly class SpecialDates
{
    /** The most days set at once. */
    public const int MAX_DAYS = 366;

    public function __construct(
        private DateRepository $dates,
        private ResourceRepository $resources,
        private ReservationRepository $reservations,
    ) {
    }

    /**
     * Sets the same hours on every day from one to another, both included, over those they had.
     *
     * @param list<array{int, int}> $hours the ranges, in minutes of the day, up to 2880 for the end of the next; none
     *                                     when closed
     *
     * @throws NotFound              when the resource does not exist
     * @throws AvailabilityException when a day or a range is not one, or there are more than 366 days
     */
    public function set(string $resourceId, string $first, string $last, array $hours): void
    {
        $resource = $this->resources->get($resourceId) ?? throw NotFound::resource($resourceId);
        $count = CalendarDays::count($first, $last);

        if ($count > self::MAX_DAYS) {
            throw InvalidStoredValue::because(\sprintf('At most %d days are set at once, not %d.', self::MAX_DAYS, $count));
        }

        // Under the lock of the reservations: none is decided on half of the days.
        $this->reservations->exclusively($resource, function () use ($resource, $first, $last, $hours): void {
            $known = [];

            foreach ($this->dates->between($resource->id, $first, $last) as $date) {
                $date->change($hours);
                $known[$date->day()] = $date;
            }

            for ($day = $first; $day <= $last; $day = CalendarDays::shift($day, 1)) {
                $known[$day] ??= StoredDate::of($resource, $day, $hours);
            }

            $this->dates->save(...array_values($known));
        });
    }

    /**
     * Gives a day back the hours of its week.
     */
    public function remove(string $resourceId, string $day): bool
    {
        return $this->dates->remove($resourceId, $day);
    }
}
