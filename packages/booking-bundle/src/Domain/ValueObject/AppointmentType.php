<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;

/**
 * A kind of appointment taken on one resource of `phil/reservation-bundle`: the lengths it offers, the step of the
 * starts it takes and its cancellation policy. The resource keeps the hours, the buffers, the notice and its own grid,
 * which still refuses a start of the step off it.
 */
final readonly class AppointmentType
{
    /** The longest length offered: an appointment that runs past a day is a stay, booked as lodging. */
    public const int LONGEST = 1440;

    /**
     * @param list<int> $durations the lengths offered, in minutes; the first is the one taken when none is asked
     * @param ?int      $step      the minutes between two starts taken, from midnight on the resource's clock; the
     *                             length asked when left out
     *
     * @throws InvalidDefinition when an identifier is empty, no length is offered, a length is out of range or offered
     *                           twice, or the step is out of range
     */
    public function __construct(
        public string $id,
        public string $resourceId,
        public array $durations,
        public CancellationPolicy $cancellation = new CancellationPolicy(),
        public ?int $step = null,
    ) {
        if ('' === $id || '' === $resourceId) {
            throw InvalidDefinition::because('An appointment type and its resource have an identifier.');
        }

        if ([] === $durations) {
            throw InvalidDefinition::because(\sprintf('The appointment type "%s" offers at least one length.', $id));
        }

        foreach ($durations as $minutes) {
            if ($minutes < 1 || $minutes > self::LONGEST) {
                throw InvalidDefinition::because(\sprintf('A length is from 1 to %d minutes, not %d.', self::LONGEST, $minutes));
            }
        }

        if (\count(array_unique($durations)) !== \count($durations)) {
            throw InvalidDefinition::because(\sprintf('The appointment type "%s" offers each length once.', $id));
        }

        if (null !== $step && ($step < 1 || $step > self::LONGEST)) {
            throw InvalidDefinition::because(\sprintf('A step between starts is from 1 to %d minutes, not %d.', self::LONGEST, $step));
        }
    }

    public function offers(int $minutes): bool
    {
        return \in_array($minutes, $this->durations, true);
    }
}
