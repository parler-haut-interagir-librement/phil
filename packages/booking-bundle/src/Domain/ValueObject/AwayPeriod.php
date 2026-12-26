<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\Reservation\Interval;

/**
 * A time when a resource takes no appointment — an absence, a holiday —, with what the person booking may read of it.
 */
final readonly class AwayPeriod
{
    /** The longest public note, in characters. */
    public const int NOTE_LENGTH = 500;

    /**
     * @param ?string $publicNote why, or whom to turn to, as shown to anyone; never a private reason
     *
     * @throws InvalidDefinition when the note is longer than 500 characters
     */
    public function __construct(
        public Interval $interval,
        public ?string $publicNote = null,
    ) {
        if (null !== $publicNote && mb_strlen($publicNote) > self::NOTE_LENGTH) {
            throw InvalidDefinition::because(\sprintf('The public note of a time away has at most %d characters.', self::NOTE_LENGTH));
        }
    }
}
