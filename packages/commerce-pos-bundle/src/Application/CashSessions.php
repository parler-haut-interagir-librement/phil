<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use DateTimeImmutable;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Repository\CashSessionRepository;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;
use Phil\CommercePosBundle\Domain\Session\CashMovementKind;
use Phil\CommercePosBundle\Domain\ValueObject\DrawerCount;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * Registers' sessions: opened on a float, cash paid in, paid out and dropped to the safe, closed on a count, and the
 * end-of-day report.
 *
 * A session is closed by its id, so that one register counts and closes another's drawer — every register of a fair
 * at the end of the day. Counted blind, a drawer's expected cash stays hidden until the count is entered, so that the
 * count is not bent towards it.
 */
final readonly class CashSessions
{
    /**
     * @param bool     $blindCount        whether an open session's report is refused, unless revealed
     * @param int|null $approvalThreshold the cash over or short, in minor units, beyond which a close waits for an
     *                                    approval; none when null
     */
    public function __construct(
        private Registers $registers,
        private CashSessionRepository $sessions,
        private RegisterSaleRepository $sales,
        private bool $blindCount = false,
        private ?int $approvalThreshold = null,
    ) {
        if (null !== $approvalThreshold && $approvalThreshold < 0) {
            throw InvalidValue::because('A cash-difference approval threshold is zero or more.');
        }
    }

    /**
     * @param string|null $taxZone the tax zone of the session, for a register away from its own; the register's when null
     */
    public function open(string $register, string $by, Money $float, DateTimeImmutable $at, bool $taxIncluded = false, ?string $taxZone = null): CashSession
    {
        $till = $this->registers->get($register);

        if ($this->sessions->openSessionOf($till->code) instanceof CashSession) {
            throw PosRefused::sessionAlreadyOpen($till->code);
        }

        [$session, $movement] = CashSession::open($till, $by, $float, $at, $taxIncluded, $taxZone);
        $this->sessions->addSession($session);
        $this->sessions->addCashMovement($movement);

        return $session;
    }

    /**
     * The register's open session.
     */
    public function current(string $register): CashSession
    {
        return $this->sessions->openSessionOf($register) ?? throw PosRefused::noOpenSession($register);
    }

    public function get(string $session): CashSession
    {
        return $this->sessions->findSession($session) ?? throw PosRefused::sessionClosed($session);
    }

    public function paidIn(string $session, Money $amount, string $by, DateTimeImmutable $at, ?string $note = null): void
    {
        $this->move($session, CashMovementKind::PaidIn, $amount, $by, $at, $note);
    }

    public function paidOut(string $session, Money $amount, string $by, DateTimeImmutable $at, ?string $note = null): void
    {
        $this->move($session, CashMovementKind::PaidOut, $amount, $by, $at, $note);
    }

    public function drop(string $session, Money $amount, string $by, DateTimeImmutable $at, ?string $note = null): void
    {
        $this->move($session, CashMovementKind::Drop, $amount, $by, $at, $note);
    }

    /**
     * Closes a session on its count, as one amount or note by note, from its own register or any other.
     */
    public function close(string $session, Money|DrawerCount $counted, string $by, DateTimeImmutable $at): SessionReport
    {
        $this->get($session)->close($counted, $by, $at, $this->approvalThreshold);

        return $this->report($session);
    }

    /**
     * Approves the difference a close found beyond the threshold; the application lets whom it chooses approve, never
     * the person who closed the session.
     */
    public function approve(string $session, string $by, DateTimeImmutable $at): void
    {
        $this->get($session)->approve($by, $at);
    }

    /**
     * @param string|null $register one register's sessions, or every register's
     *
     * @return list<CashSession> the sessions closed over the period whose difference waits for an approval, oldest first
     */
    public function awaitingApproval(DateTimeImmutable $from, DateTimeImmutable $to, ?string $register = null): array
    {
        return array_values(array_filter($this->sessions->closedBetween($from, $to, $register), static fn (CashSession $session): bool => $session->awaitsApproval()));
    }

    /**
     * The report of a session, open — so far — or closed. A drawer counted blind keeps an open session's report to
     * whom the application reveals it, a supervisor's screen for instance.
     */
    public function report(string $session, bool $reveal = false): SessionReport
    {
        $shift = $this->get($session);

        if ($this->blindCount && $shift->isOpen() && !$reveal) {
            throw PosRefused::blindCount($shift->id);
        }

        $zero = Money::zero($shift->currency());
        $totals = array_fill_keys(array_map(static fn (CashMovementKind $kind): string => $kind->value, CashMovementKind::cases()), $zero);
        $rounding = $zero;

        foreach ($this->sessions->cashMovementsOf($shift->id) as $movement) {
            $totals[$movement->kind->value] = $totals[$movement->kind->value]->add($movement->amount->abs());
            $rounding = $rounding->add($movement->rounding);
        }

        $byMethod = [];

        foreach ($this->sales->paymentsOf($shift->id) as $payment) {
            $byMethod[$payment->method] = ($byMethod[$payment->method] ?? $zero)->add($payment->amount);
        }

        ksort($byMethod);
        $tips = $zero;
        $sales = $this->sales->salesOf($shift->id);

        foreach ($sales as $sale) {
            $tips = $tips->add($sale->tip());
        }

        return new SessionReport(
            $shift,
            $totals[CashMovementKind::Float->value],
            $totals[CashMovementKind::Sale->value],
            $totals[CashMovementKind::Refund->value],
            $totals[CashMovementKind::PaidIn->value],
            $totals[CashMovementKind::PaidOut->value],
            $totals[CashMovementKind::Drop->value],
            $rounding,
            $byMethod,
            $tips,
            \count($sales),
            $this->sales->terminalPaymentsToReview($shift->id),
        );
    }

    private function move(string $session, CashMovementKind $kind, Money $amount, string $by, DateTimeImmutable $at, ?string $note): void
    {
        $shift = $this->get($session);
        $this->sessions->addCashMovement($shift->move($kind, $amount, Money::zero($shift->currency()), $by, $at, null, $note));
    }
}
