<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use Phil\ExpenseSplit\ExchangeRate;
use Phil\ExpenseSplit\Expense;
use Phil\ExpenseSplit\Group;
use Phil\ExpenseSplit\Member;
use Phil\ExpenseSplit\Settlement;
use Phil\ExpenseSplit\Split;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The groups the tests share: a weekend of play for Ana, Ben and Cleo, in Canadian dollars.
 */
final class Groups
{
    public static function cad(int $units): Money
    {
        return Money::of($units, Currency::of('CAD'));
    }

    public static function empty(): Group
    {
        return Group::of('weekend', 'Weekend of play', Currency::of('CAD'), [Member::of('ana', 'Ana'), Member::of('ben', 'Ben'), Member::of('cleo', 'Cleo')]);
    }

    /**
     * Ana paid 100.00 of groceries for the three; Ben paid 50.00 USD of gas for Ana and Cleo, at 1.3725; Cleo paid a
     * 30.00 rental, 10.00 for Ana and 20.00 for Ben; Cleo reimbursed Ana 5.00.
     */
    public static function weekend(): Group
    {
        $usd = Currency::of('USD');

        return self::empty()
            ->withExpense(Expense::of('groceries', 'Groceries', 'ana', self::cad(10_000), Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable('2026-12-11')))
            ->withExpense(Expense::of('gas', 'Gas', 'ben', Money::of(5000, $usd), Split::byPercentages(['ana' => '50', 'cleo' => '50']), new DateTimeImmutable('2026-12-11'), ExchangeRate::of($usd, Currency::of('CAD'), '1.3725')))
            ->withExpense(Expense::of('rental', 'Rental', 'cleo', self::cad(3000), Split::byAmounts(['ana' => self::cad(1000), 'ben' => self::cad(2000)]), new DateTimeImmutable('2026-12-12'), receipt: 'receipts/rental.pdf'))
            ->withSettlement(Settlement::of('s1', 'cleo', 'ana', self::cad(500), new DateTimeImmutable('2026-12-13T10:00:00Z'), 'Interac'));
    }
}
