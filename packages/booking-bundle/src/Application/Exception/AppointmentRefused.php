<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Exception;

use Phil\BookingBundle\Domain\Exception\BookingException;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use RuntimeException;

/**
 * An appointment request that the appointment type refuses before `phil/reservation` is asked anything.
 */
final class AppointmentRefused extends RuntimeException implements BookingException
{
    /**
     * @param ?AwayPeriod $away the time away that refuses the start, whose public note tells why
     */
    public function __construct(
        string $message,
        public readonly ?AwayPeriod $away = null,
    ) {
        parent::__construct($message);
    }

    public static function unknownType(string $type): self
    {
        return new self(\sprintf('No appointment type "%s".', mb_substr($type, 0, 64)));
    }

    public static function lengthNotOffered(string $type, int $minutes): self
    {
        return new self(\sprintf('The appointment type "%s" does not offer %d minutes.', $type, $minutes));
    }

    public static function offStep(string $type, int $step): self
    {
        return new self(\sprintf('The appointments of the type "%s" start every %d minutes from midnight: this start is not one.', $type, $step));
    }

    public static function away(AwayPeriod $period): self
    {
        return new self('The start meets a time when the resource is away.', $period);
    }

    public static function otherType(string $type, string $reservation): self
    {
        return new self(\sprintf('The reservation "%s" is not an appointment of the type "%s".', $reservation, $type));
    }

    public static function notReschedulable(string $type): self
    {
        return new self(\sprintf('An appointment of the type "%s" is not moved once booked.', $type));
    }

    public static function tooLateToReschedule(string $reservation): self
    {
        return new self(\sprintf('The appointment "%s" is past its notice: it is no longer moved.', $reservation));
    }

    public static function notConfirmed(string $reservation): self
    {
        return new self(\sprintf('The appointment "%s" is not confirmed: it cannot be missed.', $reservation));
    }

    public static function notStarted(string $reservation): self
    {
        return new self(\sprintf('The appointment "%s" has not started: it is not missed yet.', $reservation));
    }
}
