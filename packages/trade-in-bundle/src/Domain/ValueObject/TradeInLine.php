<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;

/**
 * One item of a trade-in: what the seller declared and the cash price quoted for it, then, once inspected, the
 * condition found, the units accepted and the unit price they are paid.
 */
final readonly class TradeInLine
{
    private function __construct(
        public string $sku,
        public string $description,
        public Condition $declaredCondition,
        public int $quantity,
        public Money $quotedUnitCash,
        public ?Condition $inspectedCondition,
        public ?int $accepted,
        public ?Money $unitCash,
    ) {
    }

    public static function quoted(Item $item, Money $unitCash): self
    {
        return self::restore($item->sku, $item->description, $item->condition, $item->quantity, $unitCash, null, null, null);
    }

    /**
     * A line as stored; the inspection is there whole or not at all.
     */
    public static function restore(string $sku, string $description, Condition $declaredCondition, int $quantity, Money $quotedUnitCash, ?Condition $inspectedCondition, ?int $accepted, ?Money $unitCash): self
    {
        $item = Item::of($sku, $description, $declaredCondition, $quantity);

        if (!$quotedUnitCash->isPositive()) {
            throw InvalidTradeIn::because('The quoted price of a line is above zero.');
        }

        if ((!$inspectedCondition instanceof Condition) !== (null === $accepted) || (null === $accepted) !== (!$unitCash instanceof Money)) {
            throw InvalidTradeIn::because('A line is inspected with its condition, its units accepted and their price, or not at all.');
        }

        if (null !== $accepted && $accepted > $item->quantity) {
            throw InvalidTradeIn::because(\sprintf('A line of %d units accepts at most %d.', $item->quantity, $item->quantity));
        }

        if ($unitCash instanceof Money && ($unitCash->isNegative() || !$unitCash->currency->equals($quotedUnitCash->currency) || ($unitCash->isZero() && 0 !== $accepted))) {
            throw InvalidTradeIn::because('The price of the units accepted is above zero, in the currency of the quote.');
        }

        return new self($item->sku, $item->description, $item->condition, $item->quantity, $quotedUnitCash, $inspectedCondition, $accepted, $unitCash);
    }

    public function inspected(Condition $condition, int $accepted, Money $unitCash): self
    {
        return self::restore($this->sku, $this->description, $this->declaredCondition, $this->quantity, $this->quotedUnitCash, $condition, $accepted, $unitCash);
    }

    public function isInspected(): bool
    {
        return null !== $this->accepted;
    }

    public function quotedCash(): Money
    {
        return $this->quotedUnitCash->multiply($this->quantity);
    }

    /**
     * The cash for the units accepted, zero before the inspection.
     */
    public function offeredCash(): Money
    {
        return $this->unitCash?->multiply($this->accepted ?? 0) ?? Money::zero($this->quotedUnitCash->currency);
    }
}
