<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Application;

use ArrayIterator;
use DateTimeImmutable;
use Phil\AccountingExportBundle\Application\AccountingExporter;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\AccountingExportBundle\Infrastructure\Format\BeancountJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\AccountingExportBundle\Tests\Fixture\ListedPayouts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountingExporter::class)]
final class AccountingExporterTest extends TestCase
{
    public function testThePayoutsOfAPeriodAreExportedOneEntryEach(): void
    {
        $source = new ListedPayouts();
        $exporter = $this->exporter($source);

        self::assertSame(['csv', 'beancount'], $exporter->formats());
        self::assertSame(['po_1', '=po_2'], array_map(static fn (JournalEntry $entry): string => $entry->reference, $exporter->entries(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02'))));
        self::assertSame(['po_1'], array_map(static fn (JournalEntry $entry): string => $entry->reference, $exporter->entries(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01'))), 'One day is a period.');
        self::assertEquals([new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01')], $source->asked[1]);

        $beancount = $exporter->export(new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2026-12-31'), 'beancount');
        self::assertSame("2026-12-02 * \"Payout =po_2\"\n  Assets:Bank  25.00 CAD\n  Liabilities:GiftCards  -25.00 CAD\n\n", $beancount);
        $payout = Payout::of('po_3', new DateTimeImmutable('2026-12-03'), Money::of(368, Currency::of('CAD')), [Activity::giftCardSold('GC-1', Money::of(368, Currency::of('CAD')))]);
        self::assertSame('Payout po_3', $exporter->entryFor($payout)->narration);
    }

    public function testAPeriodThatEndsBeforeItStartsIsRefused(): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('A period ends on or after the day it starts.');

        $this->exporter(new ListedPayouts())->entries(new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2026-12-01'));
    }

    public function testAnUnknownFormatIsRefused(): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('No format is named "qif": csv, beancount.');

        $this->exporter(new ListedPayouts())->export(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02'), 'qif');
    }

    public function testTwoFormatsOfOneNameAreRefused(): void
    {
        $this->expectException(InvalidEntry::class);
        $this->expectExceptionMessageIs('Two formats are named "csv".');

        new AccountingExporter(new ListedPayouts(), $this->chart(), [new CsvJournalFormat(), new CsvJournalFormat()]);
    }

    private function exporter(ListedPayouts $source): AccountingExporter
    {
        return new AccountingExporter($source, $this->chart(), new ArrayIterator([new CsvJournalFormat(), new BeancountJournalFormat()]));
    }

    private function chart(): ChartOfAccounts
    {
        return ChartOfAccounts::of('Assets:Bank', 'Income:Sales', 'Expenses:Fees', 'Liabilities:GiftCards', 'Assets:Suspense', ['GST' => 'Liabilities:GST']);
    }
}
