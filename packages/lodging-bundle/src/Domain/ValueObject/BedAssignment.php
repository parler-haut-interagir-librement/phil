<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;
use Phil\Reservation\Booking;

/**
 * The bed a guest sleeps in for the nights of their stay: one per guest and event.
 */
final readonly class BedAssignment
{
    /** @var non-empty-string */
    public string $event;

    /** @var non-empty-string */
    public string $guest;

    /** @var non-empty-string */
    public string $room;

    /** @var non-empty-string */
    public string $bed;

    /**
     * @throws InvalidLodging
     */
    public function __construct(string $event, string $guest, string $room, string $bed, public StayDates $dates)
    {
        $this->event = Identifier::check($event, 'event');
        $this->guest = Identifier::check($guest, 'guest');
        $this->room = Identifier::check($room, 'room');
        $this->bed = Identifier::check($bed, 'bed');
    }

    public function isBed(string $room, string $bed): bool
    {
        return $this->room === $room && $this->bed === $bed;
    }

    /**
     * The assignment as a phil/reservation booking of its bed, named by the guest.
     */
    public function booking(): Booking
    {
        return new Booking($this->guest, $this->dates->interval());
    }
}
