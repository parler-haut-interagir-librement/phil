<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\Money\Money;

/**
 * A payment received against an invoice: its reference at the processor or the bank, which an invoice takes once, the
 * amount, the day it was received and how: `card`, `transfer`, `cheque`, `cash`, or the application's own words.
 */
final readonly class Payment
{
    private function __construct(
        public string $reference,
        public Money $amount,
        public DateTimeImmutable $receivedOn,
        public string $method,
    ) {
    }

    public static function of(string $reference, Money $amount, DateTimeImmutable $receivedOn, string $method): self
    {
        if (!$amount->isPositive()) {
            throw InvalidInvoice::because('A payment is above zero.');
        }

        if (1 !== preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $method)) {
            throw InvalidInvoice::because('A payment method is up to 32 lowercase letters, digits, "_" or "-", starting with a letter.');
        }

        return new self(Text::reference($reference, 'A payment reference'), $amount, Day::of($receivedOn), $method);
    }
}
