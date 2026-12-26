<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Phil\BookingBundle\Application\Contract\AppointmentDeposits;
use Phil\BookingBundle\Application\Contract\AppointmentQuestions;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Event\AppointmentBooked;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;
use Phil\BookingBundle\Domain\ValueObject\Charge;
use Phil\BookingBundle\Domain\ValueObject\Deposit;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\Money\Money;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The appointments booked on the page, by a private link, from a proposal, or by the application for a known person.
 *
 * Each one is held first, then its link's use, its answers and its prepaid session are taken, then it is booked: what
 * fails on the way gives the rest back. One that takes a deposit stays held until `depositPaid()`. A hold left behind
 * expires by itself, and `release()` gives back what it had taken.
 */
final readonly class GuestBookings
{
    public function __construct(
        private PageTypes $types,
        private Appointments $appointments,
        private Reservations $reservations,
        private ReservationRepository $repository,
        private GuestAppointmentRepository $guests,
        private BookingLinkRepository $links,
        private TimeProposalRepository $proposals,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private ?AppointmentDeposits $deposits = null,
        private ?AppointmentQuestions $questions = null,
        private ?SessionPackages $packages = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param ?int                    $minutes the length, the type's first one when left out
     * @param ?string                 $link    the identifier of a private link, its signature already checked
     * @param array<array-key, mixed> $answers the answers to the type's questions, by field
     * @param ?string                 $holder  the stable identifier of a known person, never an email address
     * @param ?string                 $package the package of that person a session of which pays
     *
     * @throws AppointmentRefused when the type has no page, or refuses the length or the start
     * @throws GuestRefused       when the type is private, the start is past, or the link or the package is not usable
     * @throws NotFound           when the type's resource takes no reservation
     * @throws ReservationRefused when the resource refuses the start
     */
    public function book(string $type, DateTimeInterface $start, GuestDetails $guest, ?int $minutes = null, ?string $link = null, array $answers = [], ?string $holder = null, ?string $package = null): GuestAppointment
    {
        $page = $this->types->get($type);

        if ($page->private && null === $link) {
            throw GuestRefused::privateType($type);
        }

        $appointment = $this->take($page, $start, $guest, $minutes, $link, $answers, $holder, $package);
        $this->announce($appointment);

        return $appointment;
    }

    /**
     * Books one of the times proposed, once.
     *
     * @param array<array-key, mixed> $answers
     *
     * @throws AppointmentRefused when the type no longer has a page, or refuses the start
     * @throws GuestRefused       when the proposal is closed or does not have the start
     * @throws NotFound           when the type's resource takes no reservation
     * @throws ReservationRefused when the time was taken meanwhile: the proposal stays open
     */
    public function accept(string $proposal, DateTimeImmutable $start, GuestDetails $guest, array $answers = []): GuestAppointment
    {
        $found = $this->proposals->get($proposal);

        if (!$found instanceof TimeProposal || !$found->isOpen($this->clock->now())) {
            throw GuestRefused::proposalClosed();
        }

        if (!$found->proposes($start)) {
            throw GuestRefused::notProposed();
        }

        if (!$this->proposals->claim($found->id, $this->clock->now())) {
            throw GuestRefused::proposalClosed();
        }

        try {
            $appointment = $this->take($this->types->get($found->type), $start, $guest, $found->minutes, null, $answers, null, null);
        } catch (Throwable $throwable) {
            $this->attempt('reopen the proposal', $found->id, fn () => $this->proposals->reopen($found->id));

            throw $throwable;
        }

        $found->acceptedBy($appointment->reservation);
        $this->proposals->save($found);
        $this->announce($appointment);

        return $appointment;
    }

    /**
     * What the bundle keeps beside a reservation of the page.
     *
     * @throws GuestRefused when the reservation is not of the page
     */
    public function get(string $reservation): GuestAppointment
    {
        return $this->guests->get($reservation) ?? throw GuestRefused::unknownAppointment($reservation);
    }

    /**
     * The address where the deposit of an appointment held is paid.
     *
     * @throws GuestRefused when no deposit is awaited, or the hold is over
     */
    public function payDeposit(string $reservation, string $returnUrl): string
    {
        $guest = $this->get($reservation);
        $deposit = $this->depositOf($guest);

        if (DepositState::Awaited !== $guest->depositState() || !$deposit instanceof Deposit || !$this->deposits instanceof AppointmentDeposits) {
            throw GuestRefused::noDeposit($reservation);
        }

        $this->live($guest);

        return $this->deposits->pay($deposit, $returnUrl);
    }

    /**
     * Books the appointment whose deposit was paid; called by the commerce side, again without harm. A hold that expired
     * meanwhile is booked if its time is still free; if not, or if the appointment was cancelled, the deposit is given
     * back: called again after a refund that failed, it asks for the refund once more.
     *
     * @return bool whether the appointment is booked
     *
     * @throws GuestRefused when the reservation is not of the page or never had a deposit
     */
    public function depositPaid(string $reservation): bool
    {
        $guest = $this->get($reservation);
        $state = $guest->depositState() ?? throw GuestRefused::noDeposit($reservation);

        if (DepositState::Kept === $state || DepositState::Refunded === $state) {
            return false;
        }

        if (!$this->confirm($guest)) {
            $this->refund($guest);

            return false;
        }

        if (DepositState::Paid === $state) {
            return true;
        }

        $guest->settleDeposit(DepositState::Paid);
        $this->guests->save($guest);
        $this->events?->dispatch(new AppointmentBooked($guest->reservation, $guest->type));

        return true;
    }

    /**
     * Cancels an appointment. On time, or by the organiser, its deposit and its prepaid session are given back; past the
     * notice, they are kept in place of a fee, or the late fee of the policy is charged. A refund that fails is logged and
     * leaves the deposit `Paid`, the appointment cancelled all the same: `depositPaid()` asks for it again.
     *
     * @return ?Charge the fee charged, if any
     *
     * @throws GuestRefused       when it is not of the page, is over, or is not cancelled by its holder
     * @throws AppointmentRefused when its type no longer has a page
     */
    public function cancel(string $reservation, ?CancellationReason $reason = null, bool $byOrganiser = false): ?Charge
    {
        $guest = $this->get($reservation);
        $page = $this->types->get($guest->type);
        $held = $this->live($guest);

        if (!$byOrganiser) {
            $this->assertNotStarted($held);

            if (!$page->cancellable) {
                throw GuestRefused::notCancellable($page->type->id);
            }
        }

        $booked = ReservationStatus::Confirmed === $held->status();
        $kept = $booked && !$byOrganiser && $page->type->cancellation->isLate($held->interval(), $this->clock->now());
        $charge = $this->appointments->cancel($guest->type, $guest->reservation, $byOrganiser, $guest->isPrepaid());
        $guest->cancelledFor($reason);

        if (!$booked) {
            $this->giveBack($guest);
        } elseif (!$kept && null !== $guest->package()) {
            $this->packages?->giveBack($guest->package(), $guest->reservation);
        }

        // An organiser who cancels after a no-show gives back the deposit it had kept.
        $paid = DepositState::Paid === $guest->depositState() || ($byOrganiser && DepositState::Kept === $guest->depositState());

        if ($paid) {
            $guest->settleDeposit($kept ? DepositState::Kept : DepositState::Paid);
        }

        $this->guests->save($guest);

        if ($paid && !$kept) {
            $this->attempt('give back the deposit', $guest->reservation, fn () => $this->refund($guest));
        }

        $this->events?->dispatch(new AppointmentCancelled($guest->reservation, $guest->type, $byOrganiser, $reason));

        return $charge;
    }

    /**
     * Moves an appointment booked, its length kept, as `Appointments::reschedule()` allows.
     *
     * @throws AppointmentRefused when the type is not moved, its notice is past, or it refuses the start
     * @throws GuestRefused       when it is not of the page, is over, still waits for its deposit, or the start is past
     * @throws ReservationRefused when the resource refuses the start
     */
    public function move(string $reservation, DateTimeInterface $start): GuestAppointment
    {
        $this->assertToCome($start);
        $guest = $this->get($reservation);
        $held = $this->live($guest);
        $this->assertNotStarted($held);

        if (ReservationStatus::Confirmed !== $held->status()) {
            throw GuestRefused::depositAwaited($reservation);
        }

        $moved = $this->appointments->reschedule($guest->type, $guest->reservation, $start);
        $guest->moveTo($moved->interval()->end);
        $this->guests->save($guest);

        return $guest;
    }

    /**
     * Records that the person did not come: a deposit is kept, a prepaid session stays spent, and without either the
     * no-show fee of the policy is charged.
     *
     * @return ?Charge the fee charged, if any
     *
     * @throws AppointmentRefused when it is not booked or has not started
     * @throws GuestRefused       when it is not of the page
     */
    public function noShow(string $reservation): ?Charge
    {
        $guest = $this->get($reservation);
        $charge = $this->appointments->noShow($guest->type, $guest->reservation, $guest->isPrepaid());

        if (DepositState::Paid === $guest->depositState()) {
            $guest->settleDeposit(DepositState::Kept);
            $this->guests->save($guest);
        }

        return $charge;
    }

    /**
     * Gives back what a hold that expired had taken; a reservation that is not of the page, or was booked, is left as it
     * is.
     */
    public function release(string $reservation): void
    {
        $guest = $this->guests->get($reservation);

        if (!$guest instanceof GuestAppointment || ReservationStatus::Expired !== $this->repository->get($reservation)?->status()) {
            return;
        }

        $this->giveBack($guest);
        $this->guests->save($guest);
    }

    /**
     * Books, or holds until the deposit is paid. It tells nobody: a listener that fails must not undo what is booked.
     *
     * @param array<array-key, mixed> $answers
     */
    private function take(PageType $page, DateTimeInterface $start, GuestDetails $guest, ?int $minutes, ?string $link, array $answers, ?string $holder, ?string $package): GuestAppointment
    {
        $this->assertToCome($start);
        $type = $page->type->id;
        $held = $this->appointments->hold($type, $start, $minutes, $holder);
        $appointment = GuestAppointment::of($held->id, $type, $guest, $held->interval()->end, $this->clock->now());
        $saved = false;

        try {
            if (null !== $link) {
                $this->useLink($link, $type);
                $appointment->openedBy($link);
            }

            if (null !== $page->form && $this->questions instanceof AppointmentQuestions) {
                $appointment->answeredIn($this->questions->answer($page->form, $answers, $guest->locale, $holder));
            }

            if (null !== $package) {
                $appointment->paidBy($package);
            } elseif ($page->deposit instanceof Money) {
                $appointment->awaitDeposit($page->deposit);
            }

            $this->guests->save($appointment);
            $saved = true;

            // Spent only once the row names the package: whatever fails from here on, the end of the hold gives it back.
            if (null !== $package) {
                $this->spend($package, $holder, $type, $held->id);
            }

            if (!$appointment->depositState() instanceof DepositState) {
                $this->reservations->confirm($held->id);
            }
        } catch (Throwable $throwable) {
            if (!$saved) {
                $appointment->paidBy(null);
            }

            $this->giveUp($appointment);

            throw $throwable;
        }

        return $appointment;
    }

    private function announce(GuestAppointment $appointment): void
    {
        if (!$appointment->depositState() instanceof DepositState) {
            $this->events?->dispatch(new AppointmentBooked($appointment->reservation, $appointment->type));
        }
    }

    private function useLink(string $link, string $type): void
    {
        $found = $this->links->get($link);

        if (!$found instanceof BookingLink || $found->type !== $type || !$this->links->take($link, $this->clock->now())) {
            throw GuestRefused::linkNotUsable();
        }
    }

    private function spend(string $package, ?string $holder, string $type, string $reservation): void
    {
        if (null === $holder || !$this->packages instanceof SessionPackages) {
            throw GuestRefused::packageNotUsable();
        }

        $this->packages->spend($package, $holder, $type, $reservation);
    }

    /**
     * Undoes a booking that failed halfway, each part on its own: one that fails too is logged, and does not hide why
     * the booking failed.
     */
    private function giveUp(GuestAppointment $appointment): void
    {
        $id = $appointment->reservation;

        if (null !== $appointment->entry()) {
            $entry = $appointment->entry();
            $this->attempt('delete the answers', $id, fn () => $this->questions?->withdraw($entry));
        }

        $undone = $this->attempt('give back the link and the session', $id, function () use ($appointment): void {
            $this->giveBack($appointment);
            $this->guests->remove($appointment);
        });

        // Otherwise the row and its hold stay: the end of the hold tries again, by `release()`.
        if ($undone) {
            $this->attempt('cancel the hold', $id, fn (): Reservation => $this->reservations->cancel($id));
        }
    }

    /**
     * The use of the link and the prepaid session of an appointment that was never booked, and its deposit no longer
     * awaited.
     */
    private function giveBack(GuestAppointment $appointment): void
    {
        if (null !== $appointment->package()) {
            $this->packages?->giveBack($appointment->package(), $appointment->reservation);
            $appointment->paidBy(null);
        }

        if (null !== $appointment->link()) {
            $this->links->giveBack($appointment->link());
            $appointment->openedBy(null);
        }

        if (DepositState::Awaited === $appointment->depositState()) {
            $appointment->settleDeposit(DepositState::Lapsed);
        }
    }

    private function confirm(GuestAppointment $guest): bool
    {
        $status = $this->repository->get($guest->reservation)?->status();

        if (ReservationStatus::Confirmed === $status) {
            return true;
        }

        if (ReservationStatus::Held !== $status && ReservationStatus::Expired !== $status) {
            return false;
        }

        try {
            $this->reservations->confirm($guest->reservation);
        } catch (ReservationRefused) {
            return false;
        }

        return true;
    }

    private function refund(GuestAppointment $guest): void
    {
        $deposit = $this->depositOf($guest);

        if ($deposit instanceof Deposit) {
            $this->deposits?->refund($deposit);
        }

        $guest->settleDeposit(DepositState::Refunded);
        $this->guests->save($guest);
    }

    private function depositOf(GuestAppointment $guest): ?Deposit
    {
        $amount = $guest->deposit();

        return $amount instanceof Money ? new Deposit($guest->reservation, $guest->type, $amount, $guest->email) : null;
    }

    /**
     * The reservation, still held or booked.
     */
    private function live(GuestAppointment $guest): Reservation
    {
        $reservation = $this->repository->get($guest->reservation);

        return $reservation instanceof Reservation && $reservation->holdsUnits($this->clock->now()) ? $reservation : throw GuestRefused::notLive($guest->reservation);
    }

    /**
     * A resource without a minimum notice takes a start already past; the page never does.
     */
    private function assertToCome(DateTimeInterface $start): void
    {
        if ($start->getTimestamp() <= $this->clock->now()->getTimestamp()) {
            throw GuestRefused::past();
        }
    }

    private function assertNotStarted(Reservation $reservation): void
    {
        if ($this->clock->now()->getTimestamp() >= $reservation->interval()->from) {
            throw GuestRefused::started($reservation->id);
        }
    }

    /**
     * @param string           $about the reservation or the proposal concerned
     * @param Closure(): mixed $work
     *
     * @return bool whether it was done
     */
    private function attempt(string $what, string $about, Closure $work): bool
    {
        try {
            $work();
        } catch (Throwable $throwable) {
            $this->logger?->error('Booking {about}: could not {what}.', ['about' => $about, 'what' => $what, 'exception' => $throwable]);

            return false;
        }

        return true;
    }
}
