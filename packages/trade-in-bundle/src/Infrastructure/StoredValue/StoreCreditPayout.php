<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\StoredValue;

use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\Money\Money;
use Phil\TradeInBundle\Application\Port\CreditPayout;

/**
 * Grants the credit of a trade-in as a store credit of phil/commerce-stored-value-bundle, under the idempotency key of
 * the trade-in; its movement carries the note that names it.
 */
final readonly class StoreCreditPayout implements CreditPayout
{
    public function __construct(
        private StoreCredits $credits,
    ) {
    }

    #[Override]
    public function grant(string $holder, Money $credit, DateTimeImmutable $at, string $note, string $idempotencyKey): void
    {
        $this->credits->grant($holder, $credit, $at, $note, null, $idempotencyKey);
    }
}
