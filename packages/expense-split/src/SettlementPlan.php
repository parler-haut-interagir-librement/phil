<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\Money\Money;

/**
 * Proposes the reimbursements that bring every balance to zero: the member who owes the most pays the member owed the
 * most, as much as one of them needs, until no one owes anything. Each step evens at least one member, so a group of
 * n members needs n − 1 reimbursements at most.
 *
 * This greedy plan is short, not always the shortest: finding the fewest reimbursements is NP-hard. It only proposes;
 * the members record what they really paid as settlements.
 */
final class SettlementPlan
{
    /**
     * @param list<Statement> $statements the group's, whose balances add up to zero; otherwise the plan evens what it
     *                                    can and leaves the rest
     *
     * @return list<Transfer>
     */
    public static function for(array $statements): array
    {
        if ([] === $statements) {
            return [];
        }

        $balances = array_map(static fn (Statement $statement): int => $statement->balance()->minorUnits, $statements);
        $currency = $statements[0]->paid->currency;
        $transfers = [];

        while (max($balances) > 0 && min($balances) < 0) {
            // The earliest of equal balances goes first, so that the plan never depends on chance.
            $debtor = array_keys($balances, min($balances), true)[0];
            $creditor = array_keys($balances, max($balances), true)[0];
            $units = min(-$balances[$debtor], $balances[$creditor]);
            $transfers[] = new Transfer($statements[$debtor]->memberId, $statements[$creditor]->memberId, Money::of($units, $currency));
            $balances[$debtor] += $units;
            $balances[$creditor] -= $units;
        }

        return $transfers;
    }
}
