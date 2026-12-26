<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\Exception\BookingException;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Infrastructure\Translation\ViolationMessages;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Why a request was refused, in the reader's language. The messages of the exceptions are for developers: none is shown.
 */
final readonly class Refusals
{
    public const string DOMAIN = 'phil_booking';

    public function __construct(
        private ViolationMessages $violations,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return non-empty-list<string>
     */
    public function of(BookingException|ReservationRefused $refused): array
    {
        if ($refused instanceof ReservationRefused) {
            $messages = $this->violations->messages($refused->decision);

            return [] === $messages ? [$this->message('start')] : $messages;
        }

        if ($refused instanceof GuestRefused) {
            return [$this->message($refused->reason)];
        }

        if ($refused instanceof AppointmentRefused) {
            $note = $refused->away?->publicNote;

            return null === $note ? [$this->message('start')] : [$this->message('away'), $note];
        }

        return [$this->message('details')];
    }

    public function message(string $reason): string
    {
        return $this->translator->trans('refusal.'.$reason, [], self::DOMAIN);
    }
}
