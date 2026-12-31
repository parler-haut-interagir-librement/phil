<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Twig;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Application\AwayNotice;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Infrastructure\Form\DayHoursText;
use Phil\Reservation\Interval;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * In Twig, `availability_notice(resource, from, until)`: why a request was refused, for the page of an application that
 * has its own form. The filters are those of the pages of the bundle.
 */
final readonly class AvailabilityExtension
{
    public function __construct(
        private AwayNotices $notices,
    ) {
    }

    /**
     * @param string $resource its identifier
     */
    #[AsTwigFunction('availability_notice')]
    public function notice(string $resource, DateTimeInterface $from, DateTimeInterface $until, int $quantity = 1): ?AwayNotice
    {
        // Dates of a form not yet corrected: there is nothing to explain.
        if ($until->getTimestamp() <= $from->getTimestamp()) {
            return null;
        }

        return $this->notices->for($resource, new Interval(DateTimeImmutable::createFromInterface($from), DateTimeImmutable::createFromInterface($until)), $quantity);
    }

    /**
     * A span in words a person reads: its days when it covers whole ones, its moments otherwise.
     *
     * @return array{first: string, last: string, whole: bool} the last day included
     */
    #[AsTwigFilter('availability_span')]
    public function span(Interval $interval, DateTimeZone $zone): array
    {
        $first = CalendarDays::of($interval->start, $zone);
        $end = CalendarDays::of($interval->end, $zone);

        if (CalendarDays::midnight($first, $zone)->getTimestamp() === $interval->from && CalendarDays::midnight($end, $zone)->getTimestamp() === $interval->until) {
            return ['first' => $first, 'last' => CalendarDays::shift($end, -1), 'whole' => true];
        }

        return ['first' => LocalTime::text($interval->start, $zone), 'last' => LocalTime::text($interval->end, $zone), 'whole' => false];
    }

    #[AsTwigFilter('availability_moment')]
    public function moment(DateTimeInterface $moment, DateTimeZone $zone): string
    {
        return LocalTime::text($moment, $zone);
    }

    /**
     * @param list<array{int, int}> $hours
     */
    #[AsTwigFilter('availability_hours')]
    public function hours(array $hours): string
    {
        return DayHoursText::of($hours);
    }
}
