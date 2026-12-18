<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

/**
 * Who a line of an invoice is sold for, when not the seller alone — a consignor, an agent — and the rule agreed with
 * them for that line: what the seller pays them back is worked out from the line, never from the invoice as a whole.
 *
 * Both are the application's: the payee as it names them, the rule as it was agreed when the line was sold.
 */
final readonly class Beneficiary
{
    private function __construct(
        public string $payee,
        public string $rule,
    ) {
    }

    public static function of(string $payee, string $rule): self
    {
        return new self(Text::printable($payee, 64, 'A beneficiary'), Text::printable($rule, 200, "A beneficiary's rule"));
    }
}
