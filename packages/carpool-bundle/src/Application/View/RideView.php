<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

/**
 * A ride as one member reads it. The meeting point is there for the driver and the passengers accepted only; the
 * requests, with the names of who asks, for the driver only. A passenger reads how many seats are taken, never by whom,
 * and the driver how many people wait for a ride, never who nor where.
 */
final readonly class RideView
{
    /**
     * @param string|null       $meetingPoint `null` when the reader is not to know it
     * @param string|null       $request      the identifier of the reader's own request
     * @param int|null          $seatsAsked   the seats of that request, or of the proposal to answer
     * @param list<RequestLine> $requests     the requests to answer, those accepted and those declined, for the driver
     * @param string|null       $messages     where to write to the driver
     * @param string|null       $other        the ride the other way, when the reader may see it
     * @param bool              $open         whether it has not left
     * @param int|null          $waiting      how many people wait for a ride in this direction, for the driver only
     */
    public function __construct(
        public RideCard $card,
        public int $seatsTaken,
        public ?string $meetingPoint,
        public ?string $request,
        public ?int $seatsAsked,
        public array $requests,
        public ?string $messages,
        public ?string $other,
        public bool $open,
        public ?int $waiting,
    ) {
    }
}
