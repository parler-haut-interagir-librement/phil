<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\View\SlotDay;
use Phil\BookingBundle\Application\View\SlotWeek;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Psr\Clock\ClockInterface;

/**
 * The free starts of a type week by week, as the page lists them: from now, up to a year ahead.
 */
final readonly class SlotWeeks
{
    /** How many days ahead a week may start. */
    public const int MAX_DAYS_AHEAD = 366;

    public function __construct(
        private Appointments $appointments,
        private ResourceRepository $resources,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param ?string $first the first day, `YYYY-MM-DD`; today when it is left out, is no day, or is out of what is shown
     *
     * @throws AppointmentRefused when the type does not offer the length
     * @throws NotFound           when the type's resource does not exist or takes no reservation
     */
    public function week(AppointmentType $type, ?string $first = null, ?int $minutes = null): SlotWeek
    {
        $minutes ??= $type->durations[0];
        $zone = $this->zone($type);
        $today = $this->clock->now()->setTimezone($zone)->setTime(0, 0);
        $last = $today->modify(\sprintf('+%d days', self::MAX_DAYS_AHEAD));
        $from = $this->day($first, $today, $last);
        $until = $from->modify('+7 days')->setTime(0, 0);
        $listed = [];

        // One day at a time: a short step fills a week with more starts than one call lists.
        for ($day = $from; $day < $until; $day = $next) {
            $next = $day->modify('+1 day')->setTime(0, 0);
            $slots = $this->starting($type, $minutes, $day, $next);

            if ([] !== $slots) {
                $listed[] = new SlotDay($day, $slots);
            }
        }

        $previous = $from->modify('-7 days');

        return new SlotWeek(
            $minutes,
            $zone->getName(),
            $listed,
            $from->format('Y-m-d'),
            $from > $today ? max($previous, $today)->format('Y-m-d') : null,
            $until <= $last ? $until->format('Y-m-d') : null,
        );
    }

    /**
     * The IANA identifier of the clock a type's appointments are read on.
     *
     * @throws NotFound when the type's resource does not exist
     */
    public function timezone(AppointmentType $type): string
    {
        return $this->zone($type)->getName();
    }

    /**
     * Whether a start is no later than the last week the page lists.
     */
    public function reaches(DateTimeImmutable $start): bool
    {
        return $start < $this->clock->now()->modify(\sprintf('+%d days', self::MAX_DAYS_AHEAD + 7));
    }

    /**
     * The free starts from a moment until another, those already past left out: a resource without a minimum notice still
     * gives them. An appointment may end after the second moment.
     *
     * @return list<Interval>
     */
    private function starting(AppointmentType $type, int $minutes, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $now = $this->clock->now()->getTimestamp();
        $slots = $this->appointments->slots($type->id, $from, $until->add(new DateInterval(\sprintf('PT%dM', $minutes))), $minutes, Appointments::MAX_SLOTS);

        return array_values(array_filter($slots, static fn (Interval $slot): bool => $slot->from > $now && $slot->from < $until->getTimestamp()));
    }

    private function zone(AppointmentType $type): DateTimeZone
    {
        $resource = $this->resources->get($type->resourceId);

        return $resource instanceof BookableResource ? $resource->timezone() : throw NotFound::resource($type->resourceId);
    }

    private function day(?string $first, DateTimeImmutable $today, DateTimeImmutable $last): DateTimeImmutable
    {
        if (null === $first || 1 !== preg_match('/\A(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})\z/', $first, $parts) || !checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])) {
            return $today;
        }

        $day = $today->setDate((int) $parts['year'], (int) $parts['month'], (int) $parts['day']);

        return $day > $last ? $today : max($day, $today);
    }
}
