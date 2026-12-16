<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Service;

use Phil\LodgingBundle\Domain\BedRefusal;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\BedCheck;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\Reservation\Booking;
use Phil\Reservation\BookingRequest;

/**
 * Whether a guest may have a bed for their nights. The bed is a phil/reservation resource: the guests already in it
 * are its bookings, so that two guests may follow each other in the same bed on different nights. A double bed is
 * shared only by guests who asked each other.
 */
final readonly class BedBoard
{
    /**
     * @param list<BedAssignment> $assignments the beds given for the event; the guest's own is the one replaced
     * @param list<Stay>          $stays       the stays of the event, to tell who asked whom
     */
    public function check(Stay $stay, Room $room, Bed $bed, array $assignments, array $stays): BedCheck
    {
        $refusals = [];

        if (!$room->offers($stay->needs)) {
            $refusals[] = BedRefusal::NeedNotMet;
        }

        if (!$bed->suits($stay->needs)) {
            $refusals[] = BedRefusal::UpperBunk;
        }

        $sharing = array_values(array_filter(
            $assignments,
            static fn (BedAssignment $assignment): bool => $assignment->guest !== $stay->guest
                && $assignment->isBed($room->id, $bed->id)
                && $assignment->dates->overlaps($stay->dates),
        ));
        $decision = $bed->bookable()->check(
            new BookingRequest($stay->dates->interval(), $stay->dates->arrival),
            array_map(static fn (BedAssignment $assignment): Booking => $assignment->booking(), $sharing),
        );

        if (!$decision->allowed()) {
            $refusals[] = BedRefusal::Occupied;

            return new BedCheck($refusals, array_map(static fn (BedAssignment $assignment): string => $assignment->guest, $sharing));
        }

        $strangers = [];

        foreach ($sharing as $assignment) {
            $other = array_find($stays, static fn (Stay $candidate): bool => $candidate->guest === $assignment->guest);

            if (!$other instanceof Stay || !RoommateGroups::mutual($stay, $other)) {
                $strangers[] = $assignment->guest;
            }
        }

        if ([] !== $strangers) {
            $refusals[] = BedRefusal::SharedWithStranger;
        }

        return new BedCheck($refusals, $strangers);
    }
}
