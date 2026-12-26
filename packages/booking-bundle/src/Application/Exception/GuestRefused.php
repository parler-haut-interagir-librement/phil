<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Exception;

use Phil\BookingBundle\Domain\Exception\BookingException;
use RuntimeException;

/**
 * A request of the page that is refused, with the reason the visitor reads: `refusal.<reason>` in the domain
 * `phil_booking`.
 */
final class GuestRefused extends RuntimeException implements BookingException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unknownAppointment(string $reservation): self
    {
        return new self('unknown', \sprintf('No appointment of the page has the reservation "%s".', mb_substr($reservation, 0, 64)));
    }

    public static function privateType(string $type): self
    {
        return new self('private', \sprintf('The appointment type "%s" is booked by a private link or a proposal only.', $type));
    }

    public static function linkNotUsable(): self
    {
        return new self('link', 'The private link is unknown, revoked, expired, spent or of another type.');
    }

    public static function proposalClosed(): self
    {
        return new self('proposal', 'The proposal is unknown, answered, withdrawn or expired.');
    }

    public static function notProposed(): self
    {
        return new self('start', 'The start is not one of the times proposed.');
    }

    public static function past(): self
    {
        return new self('start', 'The start is past.');
    }

    public static function notFree(): self
    {
        return new self('start', 'A time proposed cannot be booked.');
    }

    public static function notLive(string $reservation): self
    {
        return new self('not_live', \sprintf('The appointment "%s" is cancelled or expired.', $reservation));
    }

    public static function started(string $reservation): self
    {
        return new self('started', \sprintf('The appointment "%s" has started: it is no longer changed on the page.', $reservation));
    }

    public static function notCancellable(string $type): self
    {
        return new self('not_cancellable', \sprintf('An appointment of the type "%s" is not cancelled on the page.', $type));
    }

    public static function noDeposit(string $reservation): self
    {
        return new self('deposit', \sprintf('The appointment "%s" waits for no deposit.', $reservation));
    }

    public static function depositAwaited(string $reservation): self
    {
        return new self('deposit_first', \sprintf('The deposit of the appointment "%s" is paid before it is moved.', $reservation));
    }

    public static function questionsClosed(string $form): self
    {
        return new self('closed', \sprintf('No form "%s" takes the answers of an appointment.', $form));
    }

    public static function packageNotUsable(): self
    {
        return new self('package', 'The package is unknown, expired, of another person or for another type.');
    }

    public static function packageSpent(): self
    {
        return new self('package_spent', 'The package has no session left.');
    }
}
