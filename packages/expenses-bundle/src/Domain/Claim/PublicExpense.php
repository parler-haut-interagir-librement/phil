<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * What the public may read of an approved claim, for a transparent budget: its title, its total and the share of
 * each category. Who asked, who was paid, the lines' descriptions and the receipts stay private.
 */
final readonly class PublicExpense
{
    /**
     * @param list<Subtotal> $byCategory the total of each category, by code
     */
    public function __construct(
        public string $id,
        public ClaimKind $kind,
        public string $title,
        public Money $total,
        public array $byCategory,
        public DateTimeImmutable $approvedAt,
        public ?DateTimeImmutable $paidAt,
    ) {
    }
}
