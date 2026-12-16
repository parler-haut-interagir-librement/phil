<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;

/**
 * An event whose guests the bundle lodges, and the date it ends: the lodging data of its guests is purged a set number
 * of days after.
 */
final readonly class LodgingEvent
{
    /** @var non-empty-string */
    public string $id;

    public DateTimeImmutable $endsOn;

    /**
     * @param string $endsOn the last day of the event, `YYYY-MM-DD`
     *
     * @throws InvalidLodging
     */
    public function __construct(string $id, string $endsOn)
    {
        $this->id = Identifier::check($id, 'event');
        $this->endsOn = StayDates::date($endsOn);
    }

    public function endDate(): string
    {
        return $this->endsOn->format('Y-m-d');
    }

    /**
     * Whether its lodging data is due for purging on a day.
     *
     * @param DateTimeImmutable $today read as a date in its own time zone
     */
    public function isDue(DateTimeImmutable $today, int $afterDays): bool
    {
        return StayDates::date($today->format('Y-m-d')) >= $this->endsOn->modify(\sprintf('+%d days', $afterDays));
    }
}
