<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\Money\Money;

/**
 * A donor's promise to give the same amount to a fund every month, opened by the order of its first gift. It falls due
 * on the day of the month it started, the last day of a shorter month standing in, at the time and in the time zone of
 * its start. The application charges each month that falls due through a new order of its line,
 * `DonationLine::renewal()`; a paused month is skipped, never caught up. A pledge a subscription bills is charged by
 * the orders of that subscription instead, and is never due here.
 */
final class Pledge
{
    /** An identifier: `p` and 24 lowercase hexadecimal digits, as `Pledge::idFor()` gives it. */
    public const string ID_PATTERN = '/^p[0-9a-f]{24}$/D';

    private PledgeStatus $status = PledgeStatus::Active;

    private DateTimeImmutable $nextDueAt;

    /** How many months were charged, the first gift included. */
    private int $charges = 1;

    private ?DateTimeImmutable $cancelledAt = null;

    /** The subscription whose orders charge the pledge; null when the application charges it. */
    private ?string $subscription = null;

    /**
     * A pledge opened by its first gift, made at `$startedAt`.
     *
     * @param string|null $customer  the stable identifier of the donor's account in commerce, null for a guest
     * @param bool        $anonymous whether the donor's name stays off every public list, for each gift of the pledge
     *
     * @throws DonationRefused when the identifier is not one `idFor()` gives, or the amount is not positive
     */
    public function __construct(
        public readonly string $id,
        public readonly string $fund,
        public readonly Money $amount,
        public private(set) ?string $customer,
        public readonly DateTimeImmutable $startedAt,
        public private(set) bool $anonymous = false,
    ) {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw DonationRefused::because(\sprintf('"%s" is not a pledge identifier.', DonationRefused::excerpt($id)));
        }

        if (!$amount->isPositive()) {
            throw DonationRefused::because(\sprintf('The pledge %s gives a positive amount each month.', $id));
        }

        $this->nextDueAt = $this->dueAfter($startedAt, false);
    }

    /**
     * The identifier of the pledge the first gift to `$fund` in the order `$orderNumber` opens: the same order and fund
     * always give the same, so that recording the order twice opens one pledge.
     */
    public static function idFor(string $orderNumber, string $fund): string
    {
        return 'p'.substr(hash('sha256', $orderNumber."\n".$fund), 0, 24);
    }

    /**
     * A pledge as it was stored.
     *
     * @throws DonationRefused when the identifier or the amount is refused, or the charges are fewer than one
     */
    public static function restore(
        string $id,
        string $fund,
        Money $amount,
        ?string $customer,
        DateTimeImmutable $startedAt,
        PledgeStatus $status,
        DateTimeImmutable $nextDueAt,
        int $charges,
        ?DateTimeImmutable $cancelledAt,
        bool $anonymous = false,
        ?string $subscription = null,
    ): self {
        if ($charges < 1) {
            throw DonationRefused::because(\sprintf('The pledge %s was charged at least once, by its first gift.', $id));
        }

        $pledge = new self($id, $fund, $amount, $customer, $startedAt, $anonymous);
        $pledge->status = $status;
        $pledge->nextDueAt = $nextDueAt;
        $pledge->charges = $charges;
        $pledge->cancelledAt = $cancelledAt;
        $pledge->subscription = $subscription;

        return $pledge;
    }

    public function status(): PledgeStatus
    {
        return $this->status;
    }

    /**
     * When the next month falls due; past it, an active pledge is due until that month is charged.
     */
    public function nextDueAt(): DateTimeImmutable
    {
        return $this->nextDueAt;
    }

    public function charges(): int
    {
        return $this->charges;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function subscription(): ?string
    {
        return $this->subscription;
    }

    /**
     * Leaves the charges to the orders of a subscription, or, with null, to the application.
     */
    public function billThrough(?string $subscription): void
    {
        $this->subscription = $subscription;
    }

    /**
     * Whether the application is to charge a month at `$now`: never for a pledge a subscription bills.
     */
    public function isDueAt(DateTimeImmutable $now): bool
    {
        return PledgeStatus::Active === $this->status && null === $this->subscription && $this->nextDueAt <= $now;
    }

    /**
     * The latest day of the pledge before the next due date that falls on the day it started, and the number of months
     * from it to that date, one or two: counted from there, a month's end that a shorter month brought back does not
     * stick.
     *
     * @return array{DateTimeImmutable, int<1, 2>}
     */
    public function anchor(): array
    {
        [$year, $month] = array_map(intval(...), explode('-', $this->nextDueAt->format('Y-n')));
        $previous = $this->dayOf($year, $month - 1);

        // Two months in a row are never both shorter than the day of the start.
        return $previous->format('j') === $this->startedAt->format('j') ? [$previous, 1] : [$this->dayOf($year, $month - 2), 2];
    }

    /**
     * What the pledge gives in a year, as an annual budget counts it.
     */
    public function annualAmount(): Money
    {
        return $this->amount->multiply(12);
    }

    /**
     * Records a month charged at `$at`. The next month is the first day of the pledge after both `$at` and the month
     * that was due: a charge made late does not move the day, and one made early covers the month due.
     */
    public function recordCharge(DateTimeImmutable $at): void
    {
        ++$this->charges;
        $this->nextDueAt = $this->dueAfter(max($at, $this->nextDueAt), false);
    }

    /**
     * @throws DonationRefused when the pledge is not active
     */
    public function pause(): void
    {
        if (PledgeStatus::Active !== $this->status) {
            throw DonationRefused::because(\sprintf('The pledge %s is %s: only an active pledge is paused.', $this->id, $this->status->value));
        }

        $this->status = PledgeStatus::Paused;
    }

    /**
     * Resumes the pledge at `$at`: the months missed are skipped, and the next falls due on the first day of the pledge
     * from `$at` on, unless the month that was due is still ahead.
     *
     * @throws DonationRefused when the pledge is not paused
     */
    public function resume(DateTimeImmutable $at): void
    {
        if (PledgeStatus::Paused !== $this->status) {
            throw DonationRefused::because(\sprintf('The pledge %s is %s: only a paused pledge is resumed.', $this->id, $this->status->value));
        }

        $this->status = PledgeStatus::Active;

        // The months paused are skipped, and a month charged before the pause is not charged again.
        $this->nextDueAt = max($this->nextDueAt, $this->dueAfter($at, true));
    }

    /**
     * Ends the pledge at `$at`: it is never charged again.
     *
     * @throws DonationRefused when it is already cancelled
     */
    public function cancel(DateTimeImmutable $at): void
    {
        if (PledgeStatus::Cancelled === $this->status) {
            throw DonationRefused::because(\sprintf('The pledge %s is already cancelled.', $this->id));
        }

        $this->status = PledgeStatus::Cancelled;
        $this->cancelledAt = $at;
    }

    /**
     * Drops who gives. An active or paused pledge is cancelled first: nobody is left to charge.
     */
    public function forgetDonor(DateTimeImmutable $at): void
    {
        if (PledgeStatus::Cancelled !== $this->status) {
            $this->cancel($at);
        }

        $this->customer = null;
        $this->anonymous = true;
    }

    /**
     * The first day of the pledge after `$moment`, or from it when `$inclusive`, in the time zone of the start.
     */
    private function dueAfter(DateTimeImmutable $moment, bool $inclusive): DateTimeImmutable
    {
        $local = $moment->setTimezone($this->startedAt->getTimezone());
        $year = (int) $local->format('Y');
        $month = (int) $local->format('n');

        $due = $this->dayOf($year, $month);

        // Past the day of this month, the day of the next always lands after the moment.
        return ($inclusive ? $due >= $local : $due > $local) ? $due : $this->dayOf($year, $month + 1);
    }

    private function dayOf(int $year, int $month): DateTimeImmutable
    {
        // Day 0 of the next month is the last of this one; setDate() carries a month past December into the next year.
        $last = (int) $this->startedAt->setDate($year, $month + 1, 0)->format('j');

        return $this->startedAt->setDate($year, $month, min((int) $this->startedAt->format('j'), $last));
    }
}
