<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Phil\Tax\Exception\TaxException;
use Phil\Tax\MultiRateTaxCalculator;
use Phil\Tax\TaxBreakdown;
use Phil\Tax\TaxRate;

/**
 * One line of an invoice: what is billed, how many, at what unit price before taxes, and the rates that apply to it.
 *
 * A negative unit price is a discount line; the invoice as a whole is never issued at zero or below.
 */
final readonly class InvoiceLine
{
    public const int MAX_QUANTITY = 1_000_000;

    /**
     * @param list<TaxRate> $taxRates
     */
    private function __construct(
        public string $description,
        public int $quantity,
        public Money $unitPrice,
        public array $taxRates,
    ) {
    }

    /**
     * @param list<TaxRate> $taxRates each code once
     */
    public static function of(string $description, int $quantity, Money $unitPrice, array $taxRates = []): self
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw InvalidInvoice::because(\sprintf('A quantity is 1 to %d.', self::MAX_QUANTITY));
        }

        $line = new self(Text::printable($description, 500, 'A line description'), $quantity, $unitPrice, $taxRates);

        // A rate given twice or an amount out of range is refused here, not when the invoice is totalled.
        try {
            $line->taxes();
        } catch (MoneyException|TaxException $exception) {
            throw InvalidInvoice::because($exception->getMessage());
        }

        return $line;
    }

    /**
     * The quantity times the unit price, before taxes.
     */
    public function subtotal(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }

    /**
     * Each rate on the line's subtotal, rounded on the line.
     */
    public function taxes(): TaxBreakdown
    {
        return new MultiRateTaxCalculator()->calculate($this->subtotal(), $this->taxRates);
    }
}
