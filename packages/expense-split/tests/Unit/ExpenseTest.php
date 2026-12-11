<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExpenseSplit\Dispute;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\ExchangeRate;
use Phil\ExpenseSplit\Expense;
use Phil\ExpenseSplit\Share;
use Phil\ExpenseSplit\Split;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Expense::class)]
final class ExpenseTest extends TestCase
{
    private function cad(int $units): Money
    {
        return Money::of($units, Currency::of('CAD'));
    }

    private function groceries(?Dispute $dispute = null): Expense
    {
        return Expense::of('e1', ' Groceries ', 'ana', $this->cad(10_000), Split::equally('ben', 'cleo'), new DateTimeImmutable('2026-12-11 23:30', new DateTimeZone('America/Toronto')), receipt: 'receipts/e1.pdf', dispute: $dispute);
    }

    public function testAnExpenseKeepsItsPartsAndShares(): void
    {
        $expense = $this->groceries();

        self::assertSame(['e1', 'Groceries', 'ana', 10_000, 'receipts/e1.pdf'], [$expense->id, $expense->title, $expense->payerId, $expense->amount->minorUnits, $expense->receipt]);
        self::assertSame('2026-12-11T00:00:00+00:00', $expense->paidOn->format(\DATE_ATOM));
        self::assertSame($expense->amount, $expense->cost);
        self::assertNull($expense->rate);
        self::assertNull($expense->dispute);
        self::assertFalse($expense->isDisputed());
        self::assertSame(['ben', 'cleo'], array_map(static fn (Share $share): string => $share->memberId, $expense->shares));
        self::assertSame(5000, $expense->shareOf('ben')->minorUnits);
        self::assertSame(5000, $expense->shareOf('cleo')->minorUnits);
        self::assertTrue($expense->shareOf('ana')->isZero());
        self::assertSame('CAD', $expense->shareOf('ana')->currency->code);
    }

    public function testThePayerAndTheParticipantsAreInvolved(): void
    {
        $expense = $this->groceries();

        self::assertTrue($expense->involves('ana'));
        self::assertTrue($expense->involves('cleo'));
        self::assertFalse($expense->involves('dan'));
        self::assertSame('receipts/e1.pdf', $expense->receiptFor('ana'));
        self::assertSame('receipts/e1.pdf', $expense->receiptFor('ben'));
        self::assertNull($expense->receiptFor('dan'));
    }

    public function testAnExpenseInAnotherCurrencyCostsTheGroupItsConversion(): void
    {
        $usd = Currency::of('USD');
        $expense = Expense::of('e2', 'Gas', 'ben', Money::of(5000, $usd), Split::equally('ana', 'ben'), new DateTimeImmutable('2026-12-11'), ExchangeRate::of($usd, Currency::of('CAD'), '1.3725'));

        self::assertSame(['USD', 5000], [$expense->amount->currency->code, $expense->amount->minorUnits]);
        self::assertSame(['CAD', 6863], [$expense->cost->currency->code, $expense->cost->minorUnits]);
        self::assertSame(3432, $expense->shareOf('ana')->minorUnits);
        self::assertSame(3431, $expense->shareOf('ben')->minorUnits);
        self::assertSame('1.3725', $expense->rate?->rate);
    }

    public function testASplitByAmountsInTheExpenseCurrencyIsConvertedWhole(): void
    {
        $usd = Currency::of('USD');
        $expense = Expense::of('e2', 'Gas', 'ben', Money::of(300, $usd), Split::byAmounts(['ana' => Money::of(100, $usd), 'ben' => Money::of(200, $usd)]), new DateTimeImmutable('2026-12-11'), ExchangeRate::of($usd, Currency::of('CAD'), '1.3725'));

        self::assertSame(412, $expense->cost->minorUnits);
        self::assertSame(137, $expense->shareOf('ana')->minorUnits);
        self::assertSame(275, $expense->shareOf('ben')->minorUnits);
    }

    public function testAZeroAmountIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the amount of an expense, 0.00 CAD, is not above zero and at most 1000000000000 units'));

        Expense::of('e1', 'Groceries', 'ana', $this->cad(0), Split::equally('ana'), new DateTimeImmutable());
    }

    public function testAmountsOfTheSplitInAnotherCurrencyAreRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the amounts of the split are in USD, the expense in CAD'));

        Expense::of('e1', 'Groceries', 'ana', $this->cad(100), Split::byAmounts(['ana' => Money::of(100, Currency::of('USD'))]), new DateTimeImmutable());
    }

    public function testAmountsOfTheSplitThatDoNotAddUpAreRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the amounts of the split add up to 0.99, not to the expense, 1.00'));

        Expense::of('e1', 'Groceries', 'ana', $this->cad(100), Split::byAmounts(['ana' => $this->cad(49), 'ben' => $this->cad(50)]), new DateTimeImmutable());
    }

    public function testARateFromAnotherCurrencyIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the rate converts from USD, not from CAD'));

        Expense::of('e1', 'Groceries', 'ana', $this->cad(100), Split::equally('ana'), new DateTimeImmutable(), ExchangeRate::of(Currency::of('USD'), Currency::of('EUR'), '0.9'));
    }

    public function testAPartBreakingARuleIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of an expense, "e 1", is not 1 to 64 letters, digits, "-" or "_"'));

        Expense::of('e 1', 'Groceries', 'ana', $this->cad(100), Split::equally('ana'), new DateTimeImmutable());
    }

    public function testATitleTooLongIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the title of an expense is longer than 200 characters'));

        Expense::of('e1', str_repeat('a', 201), 'ana', $this->cad(100), Split::equally('ana'), new DateTimeImmutable());
    }

    public function testABadPayerIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of the payer, "", is not 1 to 64 letters, digits, "-" or "_"'));

        Expense::of('e1', 'Groceries', '', $this->cad(100), Split::equally('ana'), new DateTimeImmutable());
    }

    public function testAReceiptTooLongIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the receipt of an expense is longer than 500 characters'));

        Expense::of('e1', 'Groceries', 'ana', $this->cad(100), Split::equally('ana'), new DateTimeImmutable(), receipt: str_repeat('a', 501));
    }

    public function testAnExpenseIsDisputedThenResolved(): void
    {
        $dispute = Dispute::of('cleo', 'I was not there', new DateTimeImmutable('2026-12-12'));
        $disputed = $this->groceries()->disputed($dispute);

        self::assertTrue($disputed->isDisputed());
        self::assertSame($dispute, $disputed->dispute);
        self::assertSame('receipts/e1.pdf', $disputed->receipt);
        self::assertSame(5000, $disputed->shareOf('cleo')->minorUnits);

        $resolved = $disputed->resolved();

        self::assertFalse($resolved->isDisputed());
        self::assertSame(['e1', 'Groceries', 'ana', 'receipts/e1.pdf', '2026-12-11'], [$resolved->id, $resolved->title, $resolved->payerId, $resolved->receipt, $resolved->paidOn->format('Y-m-d')]);
        self::assertSame($disputed->split, $resolved->split);
    }

    public function testThePayerMayDispute(): void
    {
        self::assertTrue($this->groceries(Dispute::of('ana', 'Wrong amount', new DateTimeImmutable()))->isDisputed());
    }

    public function testAMemberNotInvolvedMayNotDispute(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('"dan" disputes an expense that does not involve them'));

        $this->groceries()->disputed(Dispute::of('dan', 'Too expensive', new DateTimeImmutable()));
    }

    public function testAnExpenseIsDisputedOnce(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the expense "e1" is already disputed by "ben"'));

        $this->groceries(Dispute::of('ben', 'Too expensive', new DateTimeImmutable()))->disputed(Dispute::of('cleo', 'Not there', new DateTimeImmutable()));
    }

    public function testAnExpenseNotDisputedIsNotResolved(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the expense "e1" is not disputed'));

        $this->groceries()->resolved();
    }
}
