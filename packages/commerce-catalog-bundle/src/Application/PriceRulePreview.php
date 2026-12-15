<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceCatalogBundle\Domain\Model\PriceBook;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * Shows what a change to a price book would do before it is saved: for each line asked about, the unit price the
 * sale pays now and the one it would pay with the book as proposed — a new book, a book edited, a rule added or a book
 * withdrawn.
 *
 * Both prices go through the same `PriceBookPrices`, the order of the books and their rules included, so that the
 * preview never differs from what the cart then charges. Nothing is written. The proposal is a book apart, of the same
 * code: the managed book, changed in place, would already price as changed before the comparison.
 */
final readonly class PriceRulePreview
{
    /** The lines one preview compares, at most. */
    public const int MAX_LINES = 500;

    public function __construct(
        private PriceBookPrices $prices,
    ) {
    }

    /**
     * @param list<array{Sellable, PricingContext}> $lines a product sellable and the sale it is priced for
     *
     * @return list<array{sku: string, quantity: int, before: Money, after: Money, changed: bool}> in the order given
     */
    public function compare(PriceBook $proposed, array $lines): array
    {
        if (\count($lines) > self::MAX_LINES) {
            throw InvalidValue::because(\sprintf('A preview compares %d lines at most.', self::MAX_LINES));
        }

        $after = $this->prices->withBook($proposed);
        $rows = [];

        foreach ($lines as [$sellable, $context]) {
            // A product no book prices is sold at its base price, which the sellable carries.
            $before = $this->prices->priceFor($sellable, $context) ?? $sellable->unitPrice;
            $then = $after->priceFor($sellable, $context) ?? $sellable->unitPrice;
            $rows[] = ['sku' => $sellable->reference->id, 'quantity' => $context->quantity, 'before' => $before, 'after' => $then, 'changed' => !$before->equals($then)];
        }

        return $rows;
    }
}
