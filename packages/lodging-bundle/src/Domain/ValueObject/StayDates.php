<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\Reservation\Interval;

/**
 * The nights of a stay, as dates without an hour: the arrival date, the night of which is the first, and the departure
 * date, whose night is not. Two stays where one leaves the day the other arrives share no night.
 *
 * As a phil/reservation interval, a stay runs from midnight UTC of its arrival to midnight UTC of its departure: a
 * night is a date, not an instant, and the time zone of the event never moves it.
 */
final readonly class StayDates
{
    /** A stay longer than this is not the lodging of an event. */
    public const int MAX_NIGHTS = 60;

    private const string FORMAT = 'Y-m-d';

    public DateTimeImmutable $arrival;

    public DateTimeImmutable $departure;

    private function __construct(DateTimeImmutable $arrival, DateTimeImmutable $departure)
    {
        if ($departure <= $arrival) {
            throw InvalidLodging::because('A stay leaves after it arrives: at least one night.');
        }

        if ($arrival->diff($departure)->days > self::MAX_NIGHTS) {
            throw InvalidLodging::because(\sprintf('A stay lasts at most %d nights.', self::MAX_NIGHTS));
        }

        $this->arrival = $arrival;
        $this->departure = $departure;
    }

    /**
     * @param string $arrival   the date of the first night, `YYYY-MM-DD`
     * @param string $departure the date the guest leaves, `YYYY-MM-DD`
     *
     * @throws InvalidLodging
     */
    public static function of(string $arrival, string $departure): self
    {
        return new self(self::date($arrival), self::date($departure));
    }

    /**
     * A date as the bundle reads it: `YYYY-MM-DD`, a day that exists, at midnight UTC.
     *
     * @throws InvalidLodging
     */
    public static function date(string $date): DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $date, new DateTimeZone('UTC'));

        if (!$read instanceof DateTimeImmutable || $read->format(self::FORMAT) !== $date) {
            throw InvalidLodging::because('A date is written YYYY-MM-DD and exists.');
        }

        return $read;
    }

    public function nights(): int
    {
        return $this->arrival->diff($this->departure)->days;
    }

    public function overlaps(self $other): bool
    {
        return $this->arrival < $other->departure && $other->arrival < $this->departure;
    }

    public function equals(self $other): bool
    {
        return $this->arrivalDate() === $other->arrivalDate() && $this->departureDate() === $other->departureDate();
    }

    public function arrivalDate(): string
    {
        return $this->arrival->format(self::FORMAT);
    }

    public function departureDate(): string
    {
        return $this->departure->format(self::FORMAT);
    }

    public function interval(): Interval
    {
        return new Interval($this->arrival, $this->departure);
    }
}
