<?php

declare(strict_types=1);

namespace Phil\EventWeather;

use DateInterval;
use DateTimeImmutable;
use Phil\Almanac\Astronomy\Altitude;
use Phil\Almanac\Astronomy\SunTimes;
use Phil\Almanac\Astronomy\Twilight;
use Phil\Almanac\Exception\OutOfRange;
use Phil\Almanac\Place;
use Phil\EventWeather\Exception\InvalidArgument;

/**
 * How much of an event falls after dusk: its minutes between a twilight's end in the evening and its start the next
 * morning — the civil twilight by default, the Sun's centre 6° below the horizon, past which an activity outdoors needs
 * light. Under the midnight sun nothing is dark; in the polar night, everything is.
 */
final readonly class Darkness
{
    /** The longest event read, in days: an event, not a season. */
    public const int MAX_DAYS = 31;

    private function __construct(
        public int $minutes,
        public int $minutesAfterDusk,
        public ?DateTimeImmutable $from,
    ) {
    }

    /**
     * @throws InvalidArgument when the event ends before it starts, lasts more than 31 days, or falls out of the years
     *                         1000 to 3000
     */
    public static function during(EventLocation $location, DateTimeImmutable $start, DateTimeImmutable $end, Twilight $twilight = Twilight::Civil): self
    {
        if ($end < $start) {
            throw new InvalidArgument('An event ends after it starts.');
        }

        if ($end->getTimestamp() - $start->getTimestamp() > self::MAX_DAYS * 86_400) {
            throw new InvalidArgument(\sprintf('The darkness of an event is read over %d days at most.', self::MAX_DAYS));
        }

        $place = new Place($location->coordinates->latitude, $location->coordinates->longitude, $start->getTimezone());
        $light = self::light($place, $start, $end, $twilight);
        $from = $start;
        $lit = 0;

        foreach ($light as [$dawn, $dusk]) {
            $lit += max(0, min($end->getTimestamp(), $dusk->getTimestamp()) - max($start->getTimestamp(), $dawn->getTimestamp()));

            if ($dawn <= $from && $from < $dusk) {
                $from = $dusk;
            }
        }

        $seconds = $end->getTimestamp() - $start->getTimestamp();

        return new self(intdiv($seconds, 60), intdiv($seconds - $lit, 60), $from < $end ? $from : null);
    }

    /**
     * The lit spans of the solar days around the event, from dawn to dusk, merged and in order; a day under the
     * midnight sun lit from twelve hours before its solar noon to twelve hours after.
     *
     * @return list<array{DateTimeImmutable, DateTimeImmutable}>
     *
     * @throws InvalidArgument when a day falls out of the years the almanac reads
     */
    private static function light(Place $place, DateTimeImmutable $start, DateTimeImmutable $end, Twilight $twilight): array
    {
        $spans = [];

        // A day before and after: a dusk after midnight, in a white summer, belongs to the solar day before.
        for ($day = $start->modify('-1 day'); $day <= $end->modify('+1 day'); $day = $day->modify('+1 day')) {
            try {
                $solar = SunTimes::on($place, $day);
            } catch (OutOfRange $outOfRange) {
                throw new InvalidArgument($outOfRange->getMessage(), previous: $outOfRange);
            }

            $crossing = $solar->twilight($twilight);
            $span = match ($crossing->sun) {
                Altitude::Crosses => [$crossing->morning, $crossing->evening],
                Altitude::AlwaysAbove => [$solar->noon->sub(new DateInterval('PT12H')), $solar->noon->add(new DateInterval('PT12H'))],
                Altitude::AlwaysBelow => null,
            };

            if (null !== $span && $span[0] instanceof DateTimeImmutable && $span[1] instanceof DateTimeImmutable) {
                $spans[] = $span;
            }
        }

        return self::merged($spans);
    }

    /**
     * @param list<array{DateTimeImmutable, DateTimeImmutable}> $spans in the order of their days, each ending after the one before
     *
     * @return list<array{DateTimeImmutable, DateTimeImmutable}>
     */
    private static function merged(array $spans): array
    {
        $merged = [];

        foreach ($spans as [$dawn, $dusk]) {
            $last = array_key_last($merged);

            // Two days under the midnight sun meet within seconds, their solar noons drifting from day to day.
            if (null !== $last && $dawn <= $merged[$last][1]->add(new DateInterval('PT1M'))) {
                $merged[$last][1] = $dusk;

                continue;
            }

            $merged[] = [$dawn, $dusk];
        }

        return $merged;
    }
}
