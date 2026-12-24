<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentDeclined;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentPaid;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCancelled;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCompleted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanDefaulted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanEvent;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanOpened;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\Money\Money;

/**
 * An order paid in instalments, keyed by its number: the schedule and the correction period fixed when it opens, then
 * what the order's payments hold, which the application hands it. The plan never takes a payment itself.
 *
 * An instalment counts as paid once the payments cover it and every one before it, so a payment larger than asked
 * pays the next ones early. Once an instalment is due and unpaid, the buyer has the correction period, counted from
 * its due date or from the refund that made it due again, to pay it; after that the plan may be defaulted. Each change returns the events it gives, in the order
 * they happened.
 */
final class PaymentPlan
{
    private function __construct(
        public readonly string $orderNumber,
        public readonly string $terms,
        /** @var non-empty-list<Instalment> */
        public readonly array $instalments,
        public readonly int $graceDays,
        public readonly DateTimeImmutable $openedAt,
        private Money $paid,
        private PlanStatus $status,
        private ?DateTimeImmutable $closedAt,
        private ?DateTimeImmutable $dueAgainAt = null,
        private int $version = 1,
    ) {
    }

    /**
     * Pays the total of an order under the terms, from `$at`: the schedule is fixed now.
     *
     * @return array{self, list<PaymentPlanEvent>}
     *
     * @throws PaymentPlanRefused when the terms do not offer a plan for this total at this moment
     */
    public static function open(string $orderNumber, Money $total, PlanTerms $terms, DateTimeImmutable $at): array
    {
        $plan = new self($orderNumber, $terms->name, $terms->schedule($total, $at), $terms->graceDays, $at, Money::zero($total->currency), PlanStatus::Active, null);

        return [$plan, [new PaymentPlanOpened($orderNumber, $at)]];
    }

    /**
     * A plan as a store keeps it.
     *
     * @param non-empty-list<Instalment> $instalments
     */
    public static function restore(string $orderNumber, string $terms, array $instalments, int $graceDays, DateTimeImmutable $openedAt, Money $paid, PlanStatus $status, ?DateTimeImmutable $closedAt, ?DateTimeImmutable $dueAgainAt = null, int $version = 1): self
    {
        return new self($orderNumber, $terms, $instalments, $graceDays, $openedAt, $paid, $status, $closedAt, $dueAgainAt, $version);
    }

    public function status(): PlanStatus
    {
        return $this->status;
    }

    /**
     * When the plan was completed, defaulted or cancelled; `null` while it is active.
     */
    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    /**
     * When a refund or a lost dispute last made a paid instalment due again; `null` when none did.
     */
    public function dueAgainAt(): ?DateTimeImmutable
    {
        return $this->dueAgainAt;
    }

    /**
     * How many times the plan was stored: a store refuses a copy older than what it keeps.
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * Called by the store once it wrote this copy, so that it can be changed and stored again.
     */
    public function stored(int $version): void
    {
        $this->version = $version;
    }

    /**
     * What the order's payments hold, as last recorded.
     */
    public function paid(): Money
    {
        return $this->paid;
    }

    /**
     * The sum of the instalments: the order's total when the plan opened.
     */
    public function total(): Money
    {
        return Money::sum(...array_map(static fn (Instalment $instalment): Money => $instalment->amount, $this->instalments));
    }

    /**
     * What is still to pay before the goods may leave.
     */
    public function remaining(): Money
    {
        $remaining = $this->total()->subtract($this->paid);

        return $remaining->isPositive() ? $remaining : Money::zero($remaining->currency);
    }

    /**
     * How many instalments the payments cover, from the first.
     */
    public function paidInstalments(): int
    {
        $covered = Money::zero($this->paid->currency);
        $count = 0;

        foreach ($this->instalments as $instalment) {
            $covered = $covered->add($instalment->amount);

            if ($covered->isGreaterThan($this->paid)) {
                return $count;
            }

            ++$count;
        }

        return $count;
    }

    /**
     * The first instalment not paid yet; `null` once they all are.
     */
    public function nextInstalment(): ?Instalment
    {
        return $this->instalments[$this->paidInstalments()] ?? null;
    }

    /**
     * What the buyer is asked at `$at`: every instalment due by then, less what was paid; nothing once the plan is
     * closed. Paying more is never refused: it pays the next instalments early.
     */
    public function amountDue(DateTimeImmutable $at): Money
    {
        $due = Money::zero($this->paid->currency);

        if ($this->status->isClosed()) {
            return $due;
        }

        foreach ($this->instalments as $instalment) {
            if ($instalment->dueAt <= $at) {
                $due = $due->add($instalment->amount);
            }
        }

        $due = $due->subtract($this->paid);

        return $due->isPositive() ? $due : Money::zero($due->currency);
    }

    /**
     * The end of the correction period of the next instalment: the grace days from its due date, or from the refund that
     * made it due again; `null` once the plan is closed.
     */
    public function correctBy(): ?DateTimeImmutable
    {
        $next = $this->nextInstalment();

        return $next instanceof Instalment && !$this->status->isClosed() ? $this->correctionEnd($next) : null;
    }

    /**
     * Whether an instalment is due and unpaid at `$at`: the plan is in its correction period, or past it.
     */
    public function isLate(DateTimeImmutable $at): bool
    {
        return $this->amountDue($at)->isPositive();
    }

    /**
     * Follows what the order's payments hold: each instalment newly covered is paid, and the plan is completed once
     * they cover the total. A refund lowers what is held: the instalments it uncovers are due again, with a correction
     * period of their own when their date is already past.
     *
     * @return list<PaymentPlanEvent>
     *
     * @throws PaymentPlanRefused when the amount is in another currency than the plan
     */
    public function recordPaid(Money $paid, DateTimeImmutable $at): array
    {
        if ($paid->currency->code !== $this->paid->currency->code) {
            throw PaymentPlanRefused::because(\sprintf('The plan of the order %s is paid in %s, not in %s.', $this->orderNumber, $this->paid->currency->code, $paid->currency->code));
        }

        if ($this->status->isClosed()) {
            return [];
        }

        $before = $this->paidInstalments();
        $this->paid = $paid;
        $events = [];

        if ($this->paidInstalments() < $before) {
            // In the time zone of the schedule, so that its days are counted the same once read back.
            $this->dueAgainAt = $at->setTimezone($this->openedAt->getTimezone());
        }

        for ($position = $before + 1; $position <= $this->paidInstalments(); ++$position) {
            $events[] = new InstalmentPaid($this->orderNumber, $at, $position);
        }

        if (!$this->remaining()->isPositive()) {
            $this->status = PlanStatus::Completed;
            $this->closedAt = $at;
            $events[] = new PaymentPlanCompleted($this->orderNumber, $at);
        }

        return $events;
    }

    /**
     * The charge of the due instalment was declined: the buyer is told to fix their payment method by the end of the
     * correction period, which a decline does not move.
     *
     * @return list<PaymentPlanEvent>
     *
     * @throws PaymentPlanRefused when the plan is closed or nothing is due
     */
    public function recordDecline(DateTimeImmutable $at): array
    {
        $next = $this->nextInstalment();

        if (!$next instanceof Instalment || $this->status->isClosed() || $next->dueAt > $at) {
            throw PaymentPlanRefused::because(\sprintf('No instalment of the order %s is due to decline.', $this->orderNumber));
        }

        return [new InstalmentDeclined($this->orderNumber, $at, $next->position, $this->amountDue($at), $this->correctionEnd($next))];
    }

    /**
     * Ends the plan whose next instalment is still unpaid after its correction period.
     *
     * @return list<PaymentPlanEvent>
     *
     * @throws PaymentPlanRefused when the plan is closed or its correction period is not over
     */
    public function default(DateTimeImmutable $at): array
    {
        $correctBy = $this->correctBy();

        if (!$correctBy instanceof DateTimeImmutable || $at <= $correctBy) {
            throw PaymentPlanRefused::because(\sprintf('The plan of the order %s is not past a correction period.', $this->orderNumber));
        }

        $this->status = PlanStatus::Defaulted;
        $this->closedAt = $at;

        return [new PaymentPlanDefaulted($this->orderNumber, $at)];
    }

    /**
     * Gives the plan up before it is paid in full.
     *
     * @return list<PaymentPlanEvent>
     *
     * @throws PaymentPlanRefused when the plan is already closed
     */
    public function cancel(DateTimeImmutable $at): array
    {
        if ($this->status->isClosed()) {
            throw PaymentPlanRefused::because(\sprintf('The plan of the order %s is %s: it is not cancelled.', $this->orderNumber, $this->status->value));
        }

        $this->status = PlanStatus::Cancelled;
        $this->closedAt = $at;

        return [new PaymentPlanCancelled($this->orderNumber, $at)];
    }

    private function correctionEnd(Instalment $instalment): DateTimeImmutable
    {
        return max($instalment->dueAt, $this->dueAgainAt ?? $instalment->dueAt)->modify(\sprintf('+%d days', $this->graceDays));
    }
}
