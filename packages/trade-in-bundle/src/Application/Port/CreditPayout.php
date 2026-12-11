<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application\Port;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * Grants a seller the store credit of a trade-in. Asked again under the same key, it grants nothing more: a payment
 * retried after a failure never pays twice.
 */
interface CreditPayout
{
    public function grant(string $holder, Money $credit, DateTimeImmutable $at, string $note, string $idempotencyKey): void;
}
