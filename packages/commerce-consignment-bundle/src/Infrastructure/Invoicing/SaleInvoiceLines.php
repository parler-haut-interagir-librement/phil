<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Infrastructure\Invoicing;

use Phil\CommerceConsignmentBundle\Domain\Exception\ConsignmentRefused;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\ConsignmentTerms;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\Sale;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\SaleLine;
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Tax\TaxRate;

/**
 * The lines of `phil/invoicing-bundle` that bill a sale: one per layer the sale took units from, each with the consignor
 * who owned them and the terms agreed for that layer, so that what the shop owes is read from the line it was sold on.
 * The shop's own units have no beneficiary.
 */
final class SaleInvoiceLines
{
    private function __construct()
    {
    }

    /**
     * @param list<TaxRate> $taxRates
     *
     * @return list<InvoiceLine>
     */
    public static function of(Sale $sale, string $description, array $taxRates = []): array
    {
        return array_map(static fn (SaleLine $line): InvoiceLine => InvoiceLine::of(
            $description,
            $line->quantity,
            $line->margin->revenue->isNegative() ? throw ConsignmentRefused::returnInvoiced($sale->reference) : $line->unitPrice,
            $taxRates,
            $line->terms instanceof ConsignmentTerms ? Beneficiary::of($line->owner->key(), $line->terms->describe()) : null,
        ), $sale->lines);
    }
}
