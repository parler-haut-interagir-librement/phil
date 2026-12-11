<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Source;

use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\InvalidProfile;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Profile\Pivot;
use Phil\ImportWizard\Source\RowOrigin;
use Phil\ImportWizard\Source\SourceFile;
use Phil\ImportWizard\Source\SourceLimits;
use Phil\ImportWizard\Source\SourceRow;
use Phil\ImportWizard\Source\StackedRowSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StackedRowSource::class)]
#[CoversClass(SourceFile::class)]
#[CoversClass(RowOrigin::class)]
final class StackedRowSourceTest extends TestCase
{
    /**
     * @return list<array{int, list<string>, bool, string|null}>
     */
    private function rows(StackedRowSource $source): array
    {
        return array_map(
            static fn (SourceRow $row): array => [$row->line, $row->cells, $row->malformed, $row->origin?->describe()],
            iterator_to_array($source->rows(), false),
        );
    }

    public function testItUnitesTheHeadersOfTwoStockFilesAndGivesEachRowItsWarehouseAndFile(): void
    {
        $source = new StackedRowSource([
            new SourceFile('stock-quebec.csv', CsvRowSource::fromString("Référence,Quantité\nL17,12\n"), ['Dépôt' => 'Québec']),
            new SourceFile('stock-levis.csv', CsvRowSource::fromString("quantite,REFERENCE\n4,L17\n"), ['depot' => 'Lévis']),
        ]);

        self::assertSame(['Référence', 'Quantité', 'Dépôt'], $source->headers());
        self::assertSame([
            [2, ['L17', '12', 'Québec'], false, 'stock-quebec.csv:2'],
            [3, ['L17', '4', 'Lévis'], false, 'stock-levis.csv:2'],
        ], $this->rows($source));
    }

    public function testABlankRowStaysBlankAndCellsPastAFileHeaderFollowTheRow(): void
    {
        $source = new StackedRowSource([
            new SourceFile('a.csv', CsvRowSource::fromString("Code,Name\nA,x,extra\n,\n\"B\"x,y\n"), ['Depot' => 'Q']),
            new SourceFile('b.csv', CsvRowSource::fromString("Code\nC\n")),
        ]);

        self::assertSame([
            [2, ['A', 'x', 'Q', 'extra'], false, 'a.csv:2'],
            [3, ['', '', ''], false, 'a.csv:3'],
            [4, ['Bx', 'y', 'Q'], true, 'a.csv:4'],
            [5, ['C', '', ''], false, 'b.csv:2'],
        ], $this->rows($source));
    }

    public function testBlankHeadersStayColumnsOfTheirOwn(): void
    {
        $source = new StackedRowSource([
            new SourceFile('a.csv', CsvRowSource::fromString("Code,,\nA,1,2\n")),
            new SourceFile('b.csv', CsvRowSource::fromString("Code,-\nB,3\n")),
        ]);

        self::assertSame(['Code', '', '', '-'], $source->headers());
        self::assertSame([['A', '1', '2', ''], ['B', '', '', '3']], array_column($this->rows($source), 1));
    }

    public function testARowOfAPivotedFileKeepsItsPhysicalLineAndGroup(): void
    {
        $pivoted = new Pivot('Dépôt', ['stock'])->apply(CsvRowSource::fromString("Ref,Québec_stock,Lévis_stock\nL17,12,4\n"));
        $source = new StackedRowSource([new SourceFile('stock.csv', $pivoted)]);

        self::assertSame(['stock.csv:2 [Québec]', 'stock.csv:2 [Lévis]'], array_column($this->rows($source), 3));
    }

    public function testItRefusesAGivenCellWhoseHeaderTheFileHas(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The file "a.csv" already has the column "depot".');

        new StackedRowSource([new SourceFile('a.csv', CsvRowSource::fromString("Code,Dépôt\nA,Q\n"), ['depot' => 'L'])]);
    }

    public function testAHeaderOfDigitsGivenToEveryRowIsAHeaderLikeAnother(): void
    {
        $source = new StackedRowSource([new SourceFile('a.csv', CsvRowSource::fromString("Code\nA\n"), ['2026' => 'x'])]);

        self::assertSame(['Code', '2026'], $source->headers());
    }

    public function testItRefusesTwoFilesOfTheSameName(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('Two files are named "a.csv".');

        new StackedRowSource([new SourceFile('a.csv', CsvRowSource::fromString("A\n1\n")), new SourceFile('a.csv', CsvRowSource::fromString("A\n2\n"))]);
    }

    public function testItReadsOneToThirtyTwoFiles(): void
    {
        $file = static fn (int $index): SourceFile => new SourceFile('f'.$index, CsvRowSource::fromString("A\n1\n"));

        self::assertCount(32, iterator_to_array(new StackedRowSource(array_map($file, range(1, 32)))->rows(), false));

        try {
            new StackedRowSource([]);
            self::fail('No file is refused.');
        } catch (SourceRefused $sourceRefused) {
            self::assertSame('A stacked source reads 1 to 32 files.', $sourceRefused->getMessage());
        }

        $this->expectException(SourceRefused::class);
        new StackedRowSource(array_map($file, range(1, 33)));
    }

    public function testTheUnitedHeadersStayWithinTheLimitOfColumns(): void
    {
        $files = [new SourceFile('a', CsvRowSource::fromString("A,B\n1,2\n")), new SourceFile('b', CsvRowSource::fromString("C\n3\n"))];

        self::assertCount(3, new StackedRowSource($files, new SourceLimits(maxColumns: 3))->headers());

        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The files have more than 2 columns together.');
        new StackedRowSource($files, new SourceLimits(maxColumns: 2));
    }

    public function testAFileNeedsANameAndItsGivenCellsAHeader(): void
    {
        try {
            new SourceFile(' ', CsvRowSource::fromString("A\n1\n"));
            self::fail('A blank name is refused.');
        } catch (InvalidProfile $invalidProfile) {
            self::assertSame('A file of a stacked source needs a name.', $invalidProfile->getMessage());
        }

        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains('A cell given to every row of "a" needs a header with a letter or a digit.');
        new SourceFile('a', CsvRowSource::fromString("A\n1\n"), ['Depot' => 'Q', '--' => 'x']);
    }

    public function testAnOriginDescribesItsFileLineAndGroup(): void
    {
        self::assertSame('4', new RowOrigin(4)->describe());
        self::assertSame('a.csv:4', new RowOrigin(4, 'a.csv')->describe());
        self::assertSame('4 [Lévis]', new RowOrigin(4, null, 'Lévis')->describe());
        self::assertSame('a.csv:4 [Lévis]', new RowOrigin(4, 'a.csv', 'Lévis')->describe());
    }
}
