<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

use DateTimeImmutable;
use Phil\Money\Money;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;

/**
 * An order that waits for one release: its lines, some delivered as soon as they are bought, the others once the
 * release is out and the order billed. One release per order keeps one deferred balance per order.
 *
 * The price guarantee, the most the buyer pays however the order is priced later, is kept and applied by the commerce
 * core: the lowest total announced for what was already ordered, plus what each change adds at its price then. The
 * release notice comes before the balance is called. Until the lock, the buyer may be reminded that it comes, unless
 * they stopped the reminders.
 */
final class Preorder
{
    public const int MAX_LINES = 100;

    /**
     * @param non-empty-list<PreorderLine> $lines
     */
    private function __construct(
        public readonly string $orderNumber,
        public readonly string $releaseKey,
        private array $lines,
        public readonly DateTimeImmutable $placedAt,
        private Money $announcedTotal,
        private PreorderState $state,
        private ?DateTimeImmutable $noticedAt,
        private ?DateTimeImmutable $closedAt,
        private ?DateTimeImmutable $remindedAt,
        private bool $remindersStopped,
        private ?DateTimeImmutable $noticeRequestedAt,
        private ?DateTimeImmutable $cancellationDueAt,
        private ?DateTimeImmutable $billingDueAt,
    ) {
    }

    /**
     * @param list<PreorderLine> $lines
     *
     * @throws InvalidPreorder
     */
    public static function place(string $orderNumber, string $releaseKey, array $lines, Money $announcedTotal, DateTimeImmutable $at): self
    {
        return new self($orderNumber, $releaseKey, self::checked($orderNumber, $lines), $at, self::checkedTotal($orderNumber, $announcedTotal), PreorderState::Open, null, null, null, false, null, null, null);
    }

    /**
     * Rebuilds a pre-order as a store kept it, without checking it again.
     *
     * @param non-empty-list<PreorderLine> $lines
     *
     * @internal
     */
    public static function restore(string $orderNumber, string $releaseKey, array $lines, DateTimeImmutable $placedAt, Money $announcedTotal, PreorderState $state, ?DateTimeImmutable $noticedAt, ?DateTimeImmutable $closedAt, ?DateTimeImmutable $remindedAt, bool $remindersStopped, ?DateTimeImmutable $noticeRequestedAt, ?DateTimeImmutable $cancellationDueAt, ?DateTimeImmutable $billingDueAt): self
    {
        return new self($orderNumber, $releaseKey, $lines, $placedAt, $announcedTotal, $state, $noticedAt, $closedAt, $remindedAt, $remindersStopped, $noticeRequestedAt, $cancellationDueAt, $billingDueAt);
    }

    /**
     * @return non-empty-list<PreorderLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function state(): PreorderState
    {
        return $this->state;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    /**
     * The price guaranteed: what the buyer was announced, lowered by a cheaper total, raised by what they added.
     */
    public function announcedTotal(): Money
    {
        return $this->announcedTotal;
    }

    /**
     * When the application confirmed that the buyer is told the release is out; `null` until then.
     */
    public function noticedAt(): ?DateTimeImmutable
    {
        return $this->noticedAt;
    }

    /**
     * When the application was last asked to tell the buyer the release is out; `null` until then.
     */
    public function noticeRequestedAt(): ?DateTimeImmutable
    {
        return $this->noticeRequestedAt;
    }

    public function awaitsNotice(): bool
    {
        return PreorderState::Open === $this->state && !$this->noticedAt instanceof DateTimeImmutable;
    }

    /**
     * From when the application is told, or told again, that the pre-order is cancelled; `null` once it confirmed it, or
     * for a pre-order not cancelled.
     */
    public function cancellationDueAt(): ?DateTimeImmutable
    {
        return $this->cancellationDueAt;
    }

    public function awaitsCancellationNotice(): bool
    {
        return $this->cancellationDueAt instanceof DateTimeImmutable;
    }

    /**
     * From when the application is told, or told again, that the pre-order is billed, or lapsed; `null` once it confirmed
     * it, or for a pre-order neither billed nor lapsed.
     */
    public function billingDueAt(): ?DateTimeImmutable
    {
        return $this->billingDueAt;
    }

    public function awaitsBillingNotice(): bool
    {
        return $this->billingDueAt instanceof DateTimeImmutable;
    }

    /**
     * When the buyer was last reminded that the release locks; `null` until then.
     */
    public function remindedAt(): ?DateTimeImmutable
    {
        return $this->remindedAt;
    }

    public function remindersStopped(): bool
    {
        return $this->remindersStopped;
    }

    /**
     * Whether the line of this reference may leave now: a line delivered on purchase at once, unless the pre-order
     * was withdrawn or cancelled; a line delivered on release once billed.
     */
    public function mayDeliver(string $reference): bool
    {
        $line = array_find($this->lines, static fn (PreorderLine $line): bool => $line->reference === $reference);

        if (!$line instanceof PreorderLine) {
            return false;
        }

        return match ($line->delivery) {
            Delivery::OnPurchase => PreorderState::Withdrawn !== $this->state && PreorderState::Cancelled !== $this->state,
            Delivery::OnRelease => PreorderState::Billed === $this->state,
        };
    }

    /**
     * Replaces the lines after the buyer changed the order. The lowest total holds only for what was already ordered:
     * what the change adds, `$added`, the share of the new total for the added units, is guaranteed at its price now
     * (decisions of the 2026-12-11, question 47 of round 112). The release must not be locked: the caller checks it.
     *
     * @param list<PreorderLine> $lines
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function change(array $lines, Money $announcedTotal, Money $added): void
    {
        $this->open('be changed');
        $lines = self::checked($this->orderNumber, $lines);
        $announcedTotal = self::checkedTotal($this->orderNumber, $announcedTotal);

        if ($added->isNegative() || $added->isGreaterThan($announcedTotal)) {
            throw InvalidPreorder::because(\sprintf('The pre-order %s adds 0 to %s, not %s.', $this->orderNumber, $announcedTotal->toDecimal(), $added->toDecimal()));
        }

        $alreadyOrdered = $announcedTotal->subtract($added);
        $this->lines = $lines;
        $this->announcedTotal = ($alreadyOrdered->isLessThan($this->announcedTotal) ? $alreadyOrdered : $this->announcedTotal)->add($added);
    }

    /**
     * The units of each reference the change adds to the lines kept: a new reference, or a larger quantity.
     *
     * @param list<PreorderLine> $lines
     *
     * @return array<string, positive-int>
     */
    public function addedUnits(array $lines): array
    {
        $ordered = [];

        foreach ($this->lines as $line) {
            $ordered[$line->reference] = $line->quantity;
        }

        $added = [];

        foreach ($lines as $line) {
            $units = $line->quantity - ($ordered[$line->reference] ?? 0);

            if ($units > 0) {
                $added[$line->reference] = $units;
            }
        }

        return $added;
    }

    /**
     * Records that the application is asked to tell the buyer the release is out, or, with null, that it could not be
     * asked. The balance waits for {@see notice()}.
     *
     * @throws PreorderRefused
     */
    public function requestNotice(?DateTimeImmutable $at): void
    {
        $this->unnoticed();
        $this->noticeRequestedAt = $at;
    }

    /**
     * Records that the buyer is told the release is out, once: the balance waits for it.
     *
     * @throws PreorderRefused
     */
    public function notice(DateTimeImmutable $at): void
    {
        $this->unnoticed();
        $this->noticedAt = $at;
    }

    /**
     * Records that the buyer is reminded that the release locks. The caller checks the release is still open.
     *
     * @throws PreorderRefused
     */
    public function remind(DateTimeImmutable $at): void
    {
        $this->open('be reminded');

        if ($this->remindersStopped) {
            throw PreorderRefused::remindersStopped($this->orderNumber);
        }

        $this->remindedAt = $at;
    }

    /**
     * The buyer unsubscribes from the reminders of this pre-order, whatever its state; they are not asked again.
     */
    public function stopReminders(): void
    {
        $this->remindersStopped = true;
    }

    /**
     * @throws PreorderRefused
     */
    public function withdraw(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Withdrawn, $at, 'be withdrawn');
    }

    /**
     * The application is to be told from now on, until {@see confirmBilling()}.
     *
     * @throws PreorderRefused
     */
    public function bill(DateTimeImmutable $at): void
    {
        if (!$this->noticedAt instanceof DateTimeImmutable) {
            throw PreorderRefused::notNoticed($this->orderNumber);
        }

        $this->close(PreorderState::Billed, $at, 'be billed');
        $this->billingDueAt = $at;
    }

    /**
     * The application is to be told from now on, until {@see confirmBilling()}.
     *
     * @throws PreorderRefused
     */
    public function lapse(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Lapsed, $at, 'lapse');
        $this->billingDueAt = $at;
    }

    /**
     * Records from when the application is told again that the pre-order is billed, or lapsed, unless it confirms it
     * first.
     *
     * @throws PreorderRefused
     */
    public function retryBillingNotice(DateTimeImmutable $dueAt): void
    {
        $this->billedOrLapsed('have its billing told again');
        $this->billingDueAt = $dueAt;
    }

    /**
     * Records that the application took charge of the pre-order billed, or lapsed: it is not told again.
     *
     * @throws PreorderRefused
     */
    public function confirmBilling(): void
    {
        $this->billedOrLapsed('have its billing confirmed');
        $this->billingDueAt = null;
    }

    /**
     * The application is to be told from now on, until {@see confirmCancellation()}.
     *
     * @throws PreorderRefused
     */
    public function cancel(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Cancelled, $at, 'be cancelled');
        $this->cancellationDueAt = $at;
    }

    /**
     * Records from when the application is told again of the cancellation, unless it confirms it first.
     *
     * @throws PreorderRefused
     */
    public function retryCancellationNotice(DateTimeImmutable $dueAt): void
    {
        $this->cancelled('have its cancellation told again');
        $this->cancellationDueAt = $dueAt;
    }

    /**
     * Records that the application took charge of the cancellation: it is not told again.
     *
     * @throws PreorderRefused
     */
    public function confirmCancellation(): void
    {
        $this->cancelled('have its cancellation confirmed');
        $this->cancellationDueAt = null;
    }

    private function billedOrLapsed(string $step): void
    {
        if (PreorderState::Billed !== $this->state && PreorderState::Lapsed !== $this->state) {
            throw PreorderRefused::preorder($this->orderNumber, $this->state, $step);
        }
    }

    private function cancelled(string $step): void
    {
        if (PreorderState::Cancelled !== $this->state) {
            throw PreorderRefused::preorder($this->orderNumber, $this->state, $step);
        }
    }

    private function close(PreorderState $state, DateTimeImmutable $at, string $step): void
    {
        $this->open($step);
        $this->state = $state;
        $this->closedAt = $at;
    }

    private function unnoticed(): void
    {
        $this->open('be noticed');

        if ($this->noticedAt instanceof DateTimeImmutable) {
            throw PreorderRefused::alreadyNoticed($this->orderNumber);
        }
    }

    private function open(string $step): void
    {
        if (PreorderState::Open !== $this->state) {
            throw PreorderRefused::preorder($this->orderNumber, $this->state, $step);
        }
    }

    private static function checkedTotal(string $orderNumber, Money $total): Money
    {
        if (!$total->isPositive()) {
            throw InvalidPreorder::because(\sprintf('The pre-order %s announces a positive total, not %s.', $orderNumber, $total->toDecimal()));
        }

        return $total;
    }

    /**
     * @param list<PreorderLine> $lines
     *
     * @return non-empty-list<PreorderLine>
     */
    private static function checked(string $orderNumber, array $lines): array
    {
        if ([] === $lines || \count($lines) > self::MAX_LINES) {
            throw InvalidPreorder::because(\sprintf('The pre-order %s holds 1 to %d lines, not %d.', $orderNumber, self::MAX_LINES, \count($lines)));
        }

        $references = array_map(static fn (PreorderLine $line): string => $line->reference, $lines);

        if (\count(array_unique($references)) !== \count($references)) {
            throw InvalidPreorder::because(\sprintf('The pre-order %s names a reference twice.', $orderNumber));
        }

        if (!array_find($lines, static fn (PreorderLine $line): bool => Delivery::OnRelease === $line->delivery) instanceof PreorderLine) {
            throw InvalidPreorder::because(\sprintf('The pre-order %s waits for nothing: at least one line is delivered on release.', $orderNumber));
        }

        return $lines;
    }
}
