<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;

/**
 * The moments as people read and type them, in the time zone of the calendar.
 */
final readonly class LocalTime
{
    private const string FIELD = 'Y-m-d\TH:i';

    private const int FIRST_YEAR = 2000;

    private const int LAST_YEAR = 2199;

    public DateTimeZone $zone;

    public function __construct(?string $zone = null)
    {
        $this->zone = new DateTimeZone($zone ?? date_default_timezone_get());
    }

    /**
     * The value of a `datetime-local` field.
     */
    public function field(?DateTimeImmutable $moment): string
    {
        return $moment?->setTimezone($this->zone)->format(self::FIELD) ?? '';
    }

    /**
     * The moment typed in a `datetime-local` field, null when it is blank. A field left as it was gives back the moment
     * it showed: the second 1:30 of the night the clocks go back stays the second.
     *
     * @throws InputRefused when it is not a moment, or one the clocks skip
     */
    public function read(string $value, ?DateTimeImmutable $shown = null): ?DateTimeImmutable
    {
        $value = substr(trim($value), 0, 20);

        if ('' === $value) {
            return null;
        }

        if ($shown instanceof DateTimeImmutable && $value === $this->field($shown)) {
            return $shown;
        }

        $moment = DateTimeImmutable::createFromFormat('!'.self::FIELD, $value, $this->zone);

        if (!$moment instanceof DateTimeImmutable || $value !== $moment->format(self::FIELD) || !$this->isKept($moment)) {
            throw InputRefused::because(Refusal::Moment);
        }

        return $moment;
    }

    /**
     * The local midnight of a day written `Y-m-d`, or null when it is not one.
     */
    public function day(string $value): ?DateTimeImmutable
    {
        $day = 10 === \strlen($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->zone) : false;

        return $day instanceof DateTimeImmutable && $value === $day->format('Y-m-d') && $this->isKept($day) ? $day : null;
    }

    /**
     * A moment moved to another day, at the same local time; noon when it had none.
     *
     * @throws InputRefused when the day is not one, or its clocks skip that time
     */
    public function onDay(?DateTimeImmutable $moment, string $day): DateTimeImmutable
    {
        if (!$this->day($day) instanceof DateTimeImmutable) {
            throw InputRefused::because(Refusal::Moment);
        }

        $local = $moment?->setTimezone($this->zone);

        if ($day === $local?->format('Y-m-d')) {
            return $local;
        }

        return $this->read($day.'T'.($local?->format('H:i') ?? '12:00')) ?? throw InputRefused::because(Refusal::Moment);
    }

    private function isKept(DateTimeImmutable $moment): bool
    {
        $year = (int) $moment->format('Y');

        return $year >= self::FIRST_YEAR && $year <= self::LAST_YEAR;
    }
}
