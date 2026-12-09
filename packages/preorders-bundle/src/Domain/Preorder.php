<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

use DateTimeImmutable;
use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;
use Phil\PreordersBundle\Domain\Exception\PreorderRefused;

/**
 * An order that waits for one release: its lines, some delivered as soon as they are bought, the others once the
 * release is out and the order billed. One release per order keeps one deferred balance per order.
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
        private PreorderState $state,
        private ?DateTimeImmutable $closedAt,
    ) {
    }

    /**
     * @param list<PreorderLine> $lines
     *
     * @throws InvalidPreorder
     */
    public static function place(string $orderNumber, string $releaseKey, array $lines, DateTimeImmutable $at): self
    {
        return new self($orderNumber, $releaseKey, self::checked($orderNumber, $lines), $at, PreorderState::Open, null);
    }

    /**
     * Rebuilds a pre-order as a store kept it, without checking it again.
     *
     * @param non-empty-list<PreorderLine> $lines
     *
     * @internal
     */
    public static function restore(string $orderNumber, string $releaseKey, array $lines, DateTimeImmutable $placedAt, PreorderState $state, ?DateTimeImmutable $closedAt): self
    {
        return new self($orderNumber, $releaseKey, $lines, $placedAt, $state, $closedAt);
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
    public function change(array $lines): void
    {
        $this->open('be changed');
        $this->lines = self::checked($this->orderNumber, $lines);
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
