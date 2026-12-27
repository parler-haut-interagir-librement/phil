<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * An offline sale whose order has no tax zone, and so was imported without tax.
 */
final readonly class UntaxedSale
{
    /**
     * @param bool  $taxIncluded whether its prices were to include the taxes: its discrepancy then tells nothing of them
     * @param Money $discrepancy the server's total less the register's
     */
    public function __construct(
        public string $id,
        public string $register,
        public DateTimeImmutable $rungAt,
        public DateTimeImmutable $importedAt,
        public bool $taxIncluded,
        public Money $discrepancy,
    ) {
    }
}
