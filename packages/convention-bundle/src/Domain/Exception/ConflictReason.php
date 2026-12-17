<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

/**
 * Why the programme refused a session or a sign-up, for a message in the application's own words.
 */
enum ConflictReason: string
{
    /** The room has fewer tables free in the slot than the session needs. */
    case RoomFull = 'room_full';

    /** The person already holds a seat, or runs a table, in a session at the same time. */
    case PersonBusy = 'person_busy';

    /** The person has already signed up for the session, to play or to run a table. */
    case AlreadySignedUp = 'already_signed_up';

    /** Every table of the session has its game master, or the one asked for has. */
    case NoGameMasterSeat = 'no_game_master_seat';
}
