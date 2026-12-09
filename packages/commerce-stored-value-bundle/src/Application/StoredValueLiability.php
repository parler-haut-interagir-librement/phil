<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\Contract\StoredValueLedger;
use Phil\Money\Money;

/**
 * The value held on gift cards and store credit at a moment, per currency: a card sold or a credit granted is owed
 * until spent, and the accounts carry it as a liability.
 *
 * Each line sums the balances of one kind, origin and currency — paid cards, given cards, store credit —, from the
 * movements up to that moment, so a report for the end of a past month reads the same whenever it is run. Value on a
 * card past its expiry is shown apart; whether it stays owed is the law's, and the accountant's.
 */
final readonly class StoredValueLiability
{
    public function __construct(
        private StoredValueLedger $ledger,
    ) {
    }

    /**
     * @return list<LiabilityLine> by currency, then kind, then origin
     */
    public function at(DateTimeImmutable $at): array
    {
        $lines = [];

        foreach ($this->ledger->balancesAt($at) as $held) {
            $key = implode(' ', [$held->balance->currency->code, $held->kind->value, $held->origin->value ?? '']);
            $line = $lines[$key] ?? new LiabilityLine($held->balance->currency, $held->kind, $held->origin, Money::zero($held->balance->currency), Money::zero($held->balance->currency), 0);
            $expired = $held->expiresAt instanceof DateTimeImmutable && $held->expiresAt <= $at;

            $lines[$key] = new LiabilityLine(
                $line->currency,
                $line->kind,
                $line->origin,
                $expired ? $line->outstanding : $line->outstanding->add($held->balance),
                $expired ? $line->expired->add($held->balance) : $line->expired,
                $line->instruments + 1,
            );
        }

        ksort($lines);

        return array_values($lines);
    }
}
