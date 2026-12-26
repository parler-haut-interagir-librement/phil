<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use DateTimeImmutable;
use Doctrine\ORM\OptimisticLockException;
use Phil\BookingBundle\Application\AppointmentCalendar;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Exception\BookingException;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page of one appointment, opened by its signed address: its confirmation, its iCalendar file, its deposit, and its
 * move and cancellation while the type allows them. Opening it changes nothing; only a form, posted, does. No other site
 * can send one of these forms: it would need the signature of the address.
 */
final readonly class AppointmentController
{
    public function __construct(
        private PageTypes $types,
        private GuestBookings $bookings,
        private GuestLinks $addresses,
        private ReservationRepository $reservations,
        private SlotWeeks $weeks,
        private Refusals $refusals,
        private Pages $pages,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {
    }

    public function show(string $reservation, string $signature): Response
    {
        return $this->page(...$this->open($reservation, $signature));
    }

    public function calendar(string $reservation, string $signature): Response
    {
        [$guest, $page, $found] = $this->open($reservation, $signature);

        if (ReservationStatus::Held === $found->status() || ReservationStatus::Expired === $found->status()) {
            throw new NotFoundHttpException('The appointment was not booked.');
        }

        $cancelled = ReservationStatus::Cancelled === $found->status();
        $file = AppointmentCalendar::file(
            $guest->reservation,
            $found->interval(),
            $this->translator->trans($page->name()),
            $this->addresses->appointment($guest->reservation),
            $this->clock->now(),
            // A cancellation without a reason leaves the version as it was: it still comes after what the calendar has.
            $cancelled ? $guest->version() + 1 : $guest->version(),
            $cancelled,
        );

        return $this->pages->guarded(new Response($file, Response::HTTP_OK, [
            'Content-Type' => AppointmentCalendar::MEDIA_TYPE.'; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'appointment.ics'),
        ]));
    }

    public function cancel(Request $request, string $reservation, string $signature): Response
    {
        [$guest, $page, $found] = $this->open($reservation, $signature);

        try {
            $this->bookings->cancel($guest->reservation, CancellationReason::tryFrom($request->request->getString('reason')));
        } catch (BookingException $bookingException) {
            return $this->page($guest, $page, $found, $this->refusals->of($bookingException));
        } catch (OptimisticLockException) {
            // Changed at the same instant by another request, such as a second click: its page tells how it stands.
        }

        return $this->pages->redirect($this->addresses->appointment($guest->reservation));
    }

    /**
     * The free starts for a move, and the move once one is posted.
     */
    public function move(Request $request, string $reservation, string $signature): Response
    {
        [$guest, $page, $found] = $this->open($reservation, $signature);

        if (!$this->canMove($page, $found)) {
            return $this->page($guest, $page, $found, [$this->refusals->message('not_movable')]);
        }

        $refused = [];
        $start = $request->isMethod('POST') ? BookingController::start($request->request->getString('start')) : null;

        if ($start instanceof DateTimeImmutable) {
            try {
                if ($this->weeks->reaches($start)) {
                    $this->bookings->move($guest->reservation, $start);

                    return $this->pages->redirect($this->addresses->appointment($guest->reservation));
                }

                $refused = [$this->refusals->message('start')];
            } catch (BookingException|ReservationRefused $exception) {
                $refused = $this->refusals->of($exception);
            } catch (OptimisticLockException) {
                return $this->pages->redirect($this->addresses->appointment($guest->reservation));
            } catch (NotFound) {
                // A resource that takes no reservation has no week either: the page below is not found.
            }
        }

        $minutes = intdiv($found->interval()->seconds(), 60);

        try {
            $week = $this->weeks->week($page->type, $request->query->getString('from'), $page->type->offers($minutes) ? $minutes : null);
        } catch (NotFound) {
            throw new NotFoundHttpException('The appointment type takes no reservation.');
        }

        return $this->pages->render('move', [
            'page' => $page,
            'appointment' => $guest,
            'interval' => $found->interval(),
            'week' => $week,
            'refused' => $refused,
            'signature' => $signature,
        ], [] === $refused ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function pay(string $reservation, string $signature): Response
    {
        [$guest, $page, $found] = $this->open($reservation, $signature);

        try {
            return $this->pages->redirect($this->bookings->payDeposit($guest->reservation, $this->addresses->appointment($guest->reservation)));
        } catch (GuestRefused $guestRefused) {
            return $this->page($guest, $page, $found, $this->refusals->of($guestRefused));
        }
    }

    /**
     * @return array{GuestAppointment, PageType, Reservation}
     */
    private function open(string $reservation, string $signature): array
    {
        if (!$this->addresses->opensAppointment($reservation, $signature)) {
            throw new NotFoundHttpException('This address opens no appointment.');
        }

        try {
            $guest = $this->bookings->get($reservation);
            $page = $this->types->get($guest->type);
        } catch (GuestRefused|AppointmentRefused) {
            throw new NotFoundHttpException('This address opens no appointment.');
        }

        return [$guest, $page, $this->reservations->get($reservation) ?? throw new NotFoundHttpException('This address opens no appointment.')];
    }

    /**
     * @param list<string> $refused
     */
    private function page(GuestAppointment $guest, PageType $page, Reservation $found, array $refused = []): Response
    {
        $now = $this->clock->now();
        $live = $found->holdsUnits($now);
        $started = $now->getTimestamp() >= $found->interval()->from;

        return $this->pages->render('appointment', [
            'page' => $page,
            'appointment' => $guest,
            'interval' => $found->interval(),
            'status' => match (true) {
                ReservationStatus::Cancelled === $found->status() => 'cancelled',
                !$live => 'expired',
                ReservationStatus::Held === $found->status() => 'held',
                default => 'booked',
            },
            'hold_expires_at' => $found->holdExpiresAt(),
            'awaits_deposit' => $live && DepositState::Awaited === $guest->depositState(),
            'cancellable' => $live && !$started && $page->cancellable,
            'late' => $page->type->cancellation->isLate($found->interval(), $now),
            'movable' => $this->canMove($page, $found),
            'reasons' => CancellationReason::cases(),
            'refused' => $refused,
            'signature' => $this->addresses->appointmentSignature($guest->reservation),
        ], [] === $refused ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function canMove(PageType $page, Reservation $found): bool
    {
        $now = $this->clock->now();

        return ReservationStatus::Confirmed === $found->status()
            && $now->getTimestamp() < $found->interval()->from
            && $page->type->cancellation->reschedulable
            && !$page->type->cancellation->isLate($found->interval(), $now);
    }
}
