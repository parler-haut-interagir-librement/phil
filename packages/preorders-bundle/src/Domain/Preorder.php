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
 * The total announced to the buyer, when they placed or changed the order, is kept: it is the price guarantee, the
 * most the balance asks however the order is priced at release. The release notice comes before the balance is called.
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
    ) {
    }

    /**
     * @param list<PreorderLine> $lines
     *
     * @throws InvalidPreorder
     */
    public static function place(string $orderNumber, string $releaseKey, array $lines, Money $announcedTotal, DateTimeImmutable $at): self
    {
        return new self($orderNumber, $releaseKey, self::checked($orderNumber, $lines), $at, self::checkedTotal($orderNumber, $announcedTotal), PreorderState::Open, null, null);
    }

    /**
     * Rebuilds a pre-order as a store kept it, without checking it again.
     *
     * @param non-empty-list<PreorderLine> $lines
     *
     * @internal
     */
    public static function restore(string $orderNumber, string $releaseKey, array $lines, DateTimeImmutable $placedAt, Money $announcedTotal, PreorderState $state, ?DateTimeImmutable $noticedAt, ?DateTimeImmutable $closedAt): self
    {
        return new self($orderNumber, $releaseKey, $lines, $placedAt, $announcedTotal, $state, $noticedAt, $closedAt);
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

    public function announcedTotal(): Money
    {
        return $this->announcedTotal;
    }

    /**
     * When the buyer was told the release is out; `null` until then.
     */
    public function noticedAt(): ?DateTimeImmutable
    {
        return $this->noticedAt;
    }

    /**
     * Caps what the core asks once the balance is called: the order may cost more at release than announced, never
     * the buyer. Before billing the deposit stands as fixed at placement.
     */
    public function guaranteedAmountDue(Money $orderTotal, Money $coreAmountDue): Money
    {
        $excess = $orderTotal->subtract($this->announcedTotal);

        if (PreorderState::Billed !== $this->state || !$excess->isPositive()) {
            return $coreAmountDue;
        }

        $capped = $coreAmountDue->subtract($excess);

        return $capped->isPositive() ? $capped : Money::zero($capped->currency);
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
     * Replaces the lines after the buyer changed the order. The release must not be locked: the caller checks it.
     *
     * @param list<PreorderLine> $lines
     *
     * @throws InvalidPreorder
     * @throws PreorderRefused
     */
    public function change(array $lines, Money $announcedTotal): void
    {
        $this->open('be changed');
        $this->lines = self::checked($this->orderNumber, $lines);
        $this->announcedTotal = self::checkedTotal($this->orderNumber, $announcedTotal);
    }

    /**
     * Records that the buyer is told the release is out, once: the balance waits for it.
     *
     * @throws PreorderRefused
     */
    public function notice(DateTimeImmutable $at): void
    {
        $this->open('be noticed');

        if ($this->noticedAt instanceof DateTimeImmutable) {
            throw PreorderRefused::alreadyNoticed($this->orderNumber);
        }

        $this->noticedAt = $at;
    }

    /**
     * @throws PreorderRefused
     */
    public function withdraw(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Withdrawn, $at, 'be withdrawn');
    }

    /**
     * @throws PreorderRefused
     */
    public function bill(DateTimeImmutable $at): void
    {
        if (!$this->noticedAt instanceof DateTimeImmutable) {
            throw PreorderRefused::notNoticed($this->orderNumber);
        }

        $this->close(PreorderState::Billed, $at, 'be billed');
    }

    /**
     * @throws PreorderRefused
     */
    public function lapse(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Lapsed, $at, 'lapse');
    }

    /**
     * @throws PreorderRefused
     */
    public function cancel(DateTimeImmutable $at): void
    {
        $this->close(PreorderState::Cancelled, $at, 'be cancelled');
    }

    private function close(PreorderState $state, DateTimeImmutable $at, string $step): void
    {
        $this->open($step);
        $this->state = $state;
        $this->closedAt = $at;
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
