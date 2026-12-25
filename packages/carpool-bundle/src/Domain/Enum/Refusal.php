<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Enum;

/**
 * Why a value or a request is refused. The sentence shown is the translation `refusal.<value>` of the domain
 * `phil_carpool`.
 */
enum Refusal: string
{
    case Line = 'line';
    case Text = 'text';
    case Identifier = 'identifier';
    case Timezone = 'timezone';
    case Period = 'period';
    case Choice = 'choice';
    case Number = 'number';
    case Moment = 'moment';
    case Departure = 'departure';
    case ReturnBeforeOutbound = 'return_before_outbound';
    case Seats = 'seats';
    case Distance = 'distance';
    case Amount = 'amount';
    case TooMuch = 'too_much';
    case NoCostSharing = 'no_cost_sharing';
    case SeatsTaken = 'seats_taken';
    case ContributionRaised = 'contribution_raised';
    case TooManyRides = 'too_many_rides';
    case EventFull = 'event_full';
    case Departed = 'departed';
    case OwnRide = 'own_ride';
    case NotEnoughSeats = 'not_enough_seats';
    case AlreadyAsked = 'already_asked';
    case AlreadyPlaced = 'already_placed';
    case TooManyRequests = 'too_many_requests';
    case NotPending = 'not_pending';
    case NotDeclined = 'not_declined';
    case AcceptanceUnavailable = 'acceptance_unavailable';
    case WaitingClosed = 'waiting_closed';
    case WaitingFull = 'waiting_full';
    case ProposalUnavailable = 'proposal_unavailable';
    case Csrf = 'csrf';

    public function translationKey(): string
    {
        return 'refusal.'.$this->value;
    }
}
