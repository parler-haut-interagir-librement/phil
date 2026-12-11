<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Spreadsheet;

use DateTimeImmutable;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Source\SourceLimits;
use Phil\ImportWizard\Source\SourceRow;
use Phil\ImportWizard\Spreadsheet\SpreadsheetRowSource;
use Phil\Spreadsheet\Cell;
use Phil\Spreadsheet\Format;
use Phil\Spreadsheet\Spreadsheets;
use Phil\Spreadsheet\Workbook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpreadsheetRowSource::class)]
final class SpreadsheetRowSourceTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    /**
     * @param list<list<mixed>> $rows
     */
    private function xlsx(array $rows, string $sheet = 'Stock'): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), 'import-wizard-');
        $path = $base.'.xlsx';
        $this->files = [...$this->files, $base, $path];
        new Spreadsheets()->writeFile(Workbook::single($sheet, $rows), $path);

        return $path;
    }

    /**
     * @return list<array{int, list<string>}>
     */
    private function rows(SpreadsheetRowSource $source): array
    {
        return array_map(static fn (SourceRow $row): array => [$row->line, $row->cells], iterator_to_array($source->rows(), false));
    }

    public function testItReadsTheCellsOfAnXlsxSheetAsTheTextAProfileReads(): void
    {
        $path = $this->xlsx([
            [' Référence ', 'Quantité', 'Prix', 'Reçu le', 'Vu à', 'Actif'],
            ['L17', 12, 18.5, Cell::date(new DateTimeImmutable('2026-11-19')), Cell::dateTime(new DateTimeImmutable('2026-11-19 08:30:00')), true],
            ['L18', 0, 20.0, null, null, false],
        ]);
        $source = SpreadsheetRowSource::xlsx($path);

        self::assertSame(['Référence', 'Quantité', 'Prix', 'Reçu le', 'Vu à', 'Actif'], $source->headers());
        self::assertSame([
            [2, ['L17', '12', '18.5', '2026-11-19', '2026-11-19 08:30:00', '1']],
            [3, ['L18', '0', '20', '', '', '0']],
        ], $this->rows($source));
    }

    public function testTheHeaderIsTheFirstRowWithTextAndEachLineIsTheRowOfTheSheet(): void
    {
        $path = $this->xlsx([[' '], ['Code'], [], ['A']]);
        $source = new SpreadsheetRowSource(new Spreadsheets()->reader(Format::Xlsx), $path, 'Stock');

        self::assertSame(['Code'], $source->headers());
        self::assertSame([[4, ['A']]], $this->rows($source));
    }

    public function testItRefusesASheetWithoutHeader(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The sheet has no header.');

        SpreadsheetRowSource::xlsx($this->xlsx([]));
    }

    public function testItRefusesAFileItCannotRead(): void
    {
        try {
            SpreadsheetRowSource::xlsx(__DIR__.'/nothing.xlsx');
            self::fail('A missing file is refused.');
        } catch (SourceRefused $sourceRefused) {
            self::assertSame('The file cannot be read.', $sourceRefused->getMessage());
        }

        $this->expectException(SourceRefused::class);
        SpreadsheetRowSource::xlsx(__FILE__);
    }

    public function testItRefusesASheetItDoesNotHave(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The workbook has no sheet "Ventes".');

        SpreadsheetRowSource::xlsx($this->xlsx([['A']]), 'Ventes');
    }

    public function testItReadsAFileUpToItsLimitOfBytes(): void
    {
        $path = $this->xlsx([['A'], ['1']]);
        $size = (int) filesize($path);

        self::assertSame(['A'], SpreadsheetRowSource::xlsx($path, null, new SourceLimits(maxBytes: $size))->headers());

        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The file is larger than %d bytes.', $size - 1));
        SpreadsheetRowSource::xlsx($path, null, new SourceLimits(maxBytes: $size - 1));
    }

    public function testItReadsASheetUpToItsLimitsOfRowsColumnsAndCells(): void
    {
        $path = $this->xlsx([['A', 'B'], ['1', '2'], ['3', '4']]);

        self::assertCount(2, $this->rows(SpreadsheetRowSource::xlsx($path, null, new SourceLimits(maxRows: 2, maxColumns: 2, maxCells: 6))));

        foreach ([new SourceLimits(maxRows: 1), new SourceLimits(maxColumns: 1), new SourceLimits(maxCells: 5)] as $limits) {
            try {
                SpreadsheetRowSource::xlsx($path, null, $limits);
                self::fail('A sheet past a limit is refused.');
            } catch (SourceRefused $refused) {
                self::assertStringStartsWith('The sheet has more than', $refused->getMessage());
            }
        }
    }
}
