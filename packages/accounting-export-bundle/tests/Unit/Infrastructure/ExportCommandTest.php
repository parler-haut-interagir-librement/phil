<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit\Infrastructure;

use Phil\AccountingExportBundle\Application\AccountingExporter;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Infrastructure\Console\ExportCommand;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\LedgerJournalFormat;
use Phil\AccountingExportBundle\Tests\Fixture\ListedPayouts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ExportCommand::class)]
final class ExportCommandTest extends TestCase
{
    public function testTheEntriesAreWrittenToTheOutputAsTheyAre(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['from' => '2026-12-02', 'to' => '2026-12-31', '--format' => 'ledger']));
        self::assertSame("2026/12/02 Payout =po_2\n    ; entry: =po_2\n    Assets:Bank  25.00 CAD\n    Liabilities:GiftCards  -25.00 CAD\n\n", $tester->getDisplay());
    }

    public function testCsvByDefault(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['from' => '2026-12-02', 'to' => '2026-12-02']));
        self::assertStringStartsWith("date,entry,account,debit,credit,currency,narration\r\n2026-12-02,'=po_2,", $tester->getDisplay());
    }

    #[TestWith(['2026-12-1', '2026-12-31'])]
    #[TestWith(['2026-12-01', '2026-02-30'])]
    #[TestWith(['yesterday', '2026-12-31'])]
    public function testADayOfAnotherFormIsRefused(string $from, string $to): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['from' => $from, 'to' => $to], ['capture_stderr_separately' => true]));
        self::assertSame("A day is written YYYY-MM-DD.\n", $tester->getErrorOutput());
        self::assertSame('', $tester->getDisplay());
    }

    public function testARefusedExportIsReportedOnTheErrorOutput(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['from' => '2026-12-01', 'to' => '2026-12-31', '--format' => 'qif'], ['capture_stderr_separately' => true]));
        self::assertSame("No format is named \"qif\": csv, ledger.\n", $tester->getErrorOutput());
        self::assertSame('', $tester->getDisplay());
    }

    public function testAnOutputWithoutAnErrorOutputTakesTheErrors(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['from' => 'x', 'to' => 'y']));
        self::assertSame("A day is written YYYY-MM-DD.\n", $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        $exporter = new AccountingExporter(
            new ListedPayouts(),
            ChartOfAccounts::of('Assets:Bank', 'Income:Sales', 'Expenses:Fees', 'Liabilities:GiftCards', 'Assets:Suspense', ['GST' => 'Liabilities:GST']),
            [new CsvJournalFormat(), new LedgerJournalFormat()],
        );
        $application = new Application();
        $application->addCommand(new ExportCommand($exporter));

        return new CommandTester($application->find('phil:accounting:export'));
    }
}
