<?php

declare(strict_types=1);

namespace Phil\Availability;

use Phil\Availability\Exception\InvalidAbsence;
use Phil\Availability\Internal\Text;
use Phil\Reservation\Interval;

/**
 * A span when a person or a resource takes no booking, whatever its capacity. Its reason and its private note stay
 * with the team; visitors read what `forVisitors()` gives.
 */
final readonly class Absence
{
    /** The longest note, in characters. */
    public const int MAX_NOTE_LENGTH = 1000;

    /**
     * @param Interval $interval    whole days are given by `CalendarDays::interval()`
     * @param bool     $showsReason whether visitors read the reason
     * @param ?string  $publicNote  the message to a visitor who asks for a time during the absence, as plain text
     * @param ?string  $privateNote what only the team reads, as plain text
     * @param ?string  $forwardTo   the resource that takes the bookings asked for meanwhile
     *
     * @throws InvalidAbsence when an identifier or a note is out of bounds, or the resource is forwarded to itself
     */
    public function __construct(
        public string $id,
        public string $resourceId,
        public Interval $interval,
        public AbsenceReason $reason = AbsenceReason::Unspecified,
        public bool $showsReason = false,
        public ?string $publicNote = null,
        public ?string $privateNote = null,
        public ?string $forwardTo = null,
    ) {
        foreach (['absence' => $id, 'resource' => $resourceId, 'resource forwarded to' => $forwardTo] as $what => $identifier) {
            if (null !== $identifier && !Text::isId($identifier)) {
                throw InvalidAbsence::because(\sprintf('The identifier of the %s is 1 to %d bytes, on one line.', $what, Text::MAX_ID_BYTES));
            }
        }

        foreach ([$publicNote, $privateNote] as $note) {
            if (null !== $note && !Text::isText($note, self::MAX_NOTE_LENGTH)) {
                throw InvalidAbsence::because(\sprintf('A note is a text of 1 to %d characters.', self::MAX_NOTE_LENGTH));
            }
        }

        if ($forwardTo === $resourceId) {
            throw InvalidAbsence::because('An absent resource does not forward its bookings to itself.');
        }
    }

    public function during(Interval $interval): bool
    {
        return $this->interval->overlaps($interval);
    }

    /**
     * What a visitor may read of it.
     */
    public function forVisitors(): PublicAbsence
    {
        return new PublicAbsence($this->resourceId, $this->interval, $this->showsReason ? $this->reason : null, $this->publicNote);
    }
}
