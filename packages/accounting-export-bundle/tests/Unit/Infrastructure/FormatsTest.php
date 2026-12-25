<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Account;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Posting;
use Phil\AccountingExportBundle\Infrastructure\Format\BeancountJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\LedgerJournalFormat;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvJournalFormat::class)]
#[CoversClass(BeancountJournalFormat::class)]
#[CoversClass(LedgerJournalFormat::class)]
final class FormatsTest extends TestCase
{
    public function testCsv(): void
    {
        $format = new CsvJournalFormat();

        self::assertSame('csv', $format->name());
        self::assertSame(
            "date,entry,account,debit,credit,currency,narration\r\n"
            ."2026-12-01,po_1,Assets:Bank,101.50,,CAD,Payout po_1\r\n"
            ."2026-12-01,po_1,Income:Sales,,100.00,CAD,Payout po_1\r\n"
            ."2026-12-01,po_1,Expenses:Fees,3.50,,CAD,Payout po_1\r\n"
            ."2026-12-01,po_1,Liabilities:GST,,5.00,CAD,Payout po_1\r\n"
            ."2026-12-02,'=HYPERLINK(1),4000,1,,JPY,\"Le \"\"dépôt\"\", enfin\"\r\n"
            ."2026-12-02,'=HYPERLINK(1),4100,,1,JPY,\"Le \"\"dépôt\"\", enfin\"\r\n",
            $format->write([$this->entry(), $this->hostile()]),
        );
        self::assertSame("date,entry,account,debit,credit,currency,narration\r\n", $format->write([]));
    }

    #[TestWith(['=1+1', "'=1+1"])]
    #[TestWith(['+1', "'+1"])]
    #[TestWith(['-1', "'-1"])]
    #[TestWith(['@SUM', "'@SUM"])]
    #[TestWith(["\tx", "'\tx"])]
    #[TestWith(["\rx", "'\rx"])]
    #[TestWith(["\nx", "'\nx"])]
    #[TestWith(["\u{FF1D}1", "'\u{FF1D}1"])]
    #[TestWith(["\u{FF0B}1", "'\u{FF0B}1"])]
    #[TestWith(["\u{FF0D}1", "'\u{FF0D}1"])]
    #[TestWith(["\u{FF20}A1", "'\u{FF20}A1"])]
    #[TestWith(["\u{FF1C}1", "\u{FF1C}1"])]
    #[TestWith(["a\u{FF1D}1", "a\u{FF1D}1"])]
    #[TestWith(['a=1', 'a=1'])]
    #[TestWith(['', ''])]
    public function testACellIsDefusedAgainstFormulas(string $value, string $cell): void
    {
        self::assertSame($cell, CsvJournalFormat::cell($value));
    }

    public function testACellWithABreakIsQuoted(): void
    {
        $line = "date,entry,account,debit,credit,currency,narration\r\n";
        $rows = new CsvJournalFormat()->write([JournalEntry::of(new DateTimeImmutable('2026-12-01'), "a\rb", 'N', [$this->posting('A', 1, 'CAD'), $this->posting('B', -1, 'CAD')])]);

        self::assertStringStartsWith($line."2026-12-01,\"a\rb\",A,0.01,,CAD,N\r\n", $rows);
        self::assertStringContainsString(",\"a\nb\",", new CsvJournalFormat()->write([JournalEntry::of(new DateTimeImmutable('2026-12-01'), "a\nb", 'N', [$this->posting('A', 1, 'CAD'), $this->posting('B', -1, 'CAD')])]));
    }

    public function testBeancount(): void
    {
        $format = new BeancountJournalFormat();

        self::assertSame('beancount', $format->name());
        self::assertSame(
            "2026-12-01 * \"Payout po_1\"\n"
            ."  Assets:Bank  101.50 CAD\n"
            ."  Income:Sales  -100.00 CAD\n"
            ."  Expenses:Fees  3.50 CAD\n"
            ."  Liabilities:GST  -5.00 CAD\n"
            ."\n"
            ."2026-12-02 * \"A \\\"quote\\\" and a \\\\\"\n"
            ."  Equity:Opening  1 JPY\n"
            ."  Assets:Cash  -1 JPY\n"
            ."\n",
            $format->write([$this->entry(), JournalEntry::of(new DateTimeImmutable('2026-12-02'), 'e', 'A "quote" and a \\', [$this->posting('Equity:Opening', 1, 'JPY'), $this->posting('Assets:Cash', -1, 'JPY')])]),
        );
        self::assertSame('', $format->write([]));
    }

    public function testBeancountRefusesAnAccountOfAnotherKind(): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('Beancount names an account from Assets, Liabilities, Equity, Income or Expenses: "4000" is none of them.');

        new BeancountJournalFormat()->write([$this->hostile()]);
    }

    public function testLedger(): void
    {
        $format = new LedgerJournalFormat();

        self::assertSame('ledger', $format->name());
        self::assertSame(
            "2026/12/01 Payout po_1\n"
            ."    Assets:Bank  101.50 CAD\n"
            ."    Income:Sales  -100.00 CAD\n"
            ."    Expenses:Fees  3.50 CAD\n"
            ."    Liabilities:GST  -5.00 CAD\n"
            ."\n"
            ."2026/12/02 Le \"dépôt\", enfin\n"
            ."    4000  1 JPY\n"
            ."    4100  -1 JPY\n"
            ."\n",
            $format->write([$this->entry(), $this->hostile()]),
        );
        self::assertStringStartsWith('2026/12/02 Deposit, then a comment', $format->write([JournalEntry::of(new DateTimeImmutable('2026-12-02'), 'e', 'Deposit; then a comment', [$this->posting('A', 1, 'CAD'), $this->posting('B', -1, 'CAD')])]));
        self::assertSame('', $format->write([]));
    }

    private function entry(): JournalEntry
    {
        return JournalEntry::of(new DateTimeImmutable('2026-12-01'), 'po_1', 'Payout po_1', [
            $this->posting('Assets:Bank', 10_150, 'CAD'),
            $this->posting('Income:Sales', -10_000, 'CAD'),
            $this->posting('Expenses:Fees', 350, 'CAD'),
            $this->posting('Liabilities:GST', -500, 'CAD'),
        ]);
    }

    /**
     * An entry whose reference a spreadsheet would run and whose narration needs quoting.
     */
    private function hostile(): JournalEntry
    {
        return JournalEntry::of(new DateTimeImmutable('2026-12-02'), '=HYPERLINK(1)', 'Le "dépôt", enfin', [$this->posting('4000', 1, 'JPY'), $this->posting('4100', -1, 'JPY')]);
    }

    private function posting(string $account, int $units, string $currency): Posting
    {
        return new Posting(Account::of($account), Money::of($units, Currency::of($currency)));
    }
}
