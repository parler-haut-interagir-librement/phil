<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Source;

use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\InvalidProfile;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Profile\Pivot;
use Phil\ImportWizard\Source\PivotedRowSource;
use Phil\ImportWizard\Source\SourceFile;
use Phil\ImportWizard\Source\SourceRow;
use Phil\ImportWizard\Source\StackedRowSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PivotedRowSource::class)]
#[CoversClass(Pivot::class)]
final class PivotedRowSourceTest extends TestCase
{
    private function stock(): Pivot
    {
        return new Pivot('Dépôt', ['stock', 'réservé']);
    }

    /**
     * @return list<array{int, list<string>, bool, string|null}>
     */
    private function rows(PivotedRowSource $source): array
    {
        return array_map(
            static fn (SourceRow $row): array => [$row->line, $row->cells, $row->malformed, $row->origin?->describe()],
            iterator_to_array($source->rows(), false),
        );
    }

    public function testItReadsOneRowPerBookAsOneRowPerBookAndWarehouse(): void
    {
        $source = $this->stock()->apply(CsvRowSource::fromString("Référence,Québec_stock,Lévis_réservé,Lévis_stock,Québec_réservé\nL17,12,1,4,3\n"));

        self::assertSame(['Référence', 'Dépôt', 'stock', 'réservé'], $source->headers());
        self::assertSame([
            [2, ['L17', 'Québec', '12', '3'], false, '2 [Québec]'],
            [3, ['L17', 'Lévis', '4', '1'], false, '2 [Lévis]'],
        ], $this->rows($source));
    }

    public function testMovingTheColumnsKeepsTheSameAssociations(): void
    {
        $moved = $this->stock()->apply(CsvRowSource::fromString("Lévis_stock,Québec_réservé,Référence,QUEBEC_Stock,lévis_RESERVE\n4,3,L17,12,1\n"));

        self::assertSame([['L17', 'Lévis', '4', '1'], ['L17', 'Québec', '12', '3']], array_column($this->rows($moved), 1));
    }

    public function testAGroupWhoseCellsAreBlankGivesNoRowAndAMissingFieldIsBlank(): void
    {
        $source = new Pivot('Depot', ['stock', 'reserved'], ' / ')->apply(CsvRowSource::fromString("Ref,A / stock,B / stock,B / reserved\nL1,5, ,2\nL2,,,\n,\nL3,1,2,3,extra\n"));

        self::assertSame([
            [2, ['L1', 'A', '5', ''], false, '2 [A]'],
            [3, ['L1', 'B', ' ', '2'], false, '2 [B]'],
            [4, ['L3', 'A', '1', '', 'extra'], false, '5 [A]'],
            [5, ['L3', 'B', '2', '3', 'extra'], false, '5 [B]'],
        ], $this->rows($source));
    }

    public function testAMalformedRowStaysMalformed(): void
    {
        $source = $this->stock()->apply(CsvRowSource::fromString("Ref,Q_stock\n\"L1\"x,2\n"));

        self::assertSame([[2, ['L1x', 'Q', '2', ''], true, '2 [Q]']], $this->rows($source));
    }

    public function testAFileAlreadyOneRowPerGroupIsReadAsItIs(): void
    {
        $csv = "import_line,import_errors,Référence,Dépôt,stock,réservé\n2 [Québec],x,L17,Québec,12,3\n";
        $source = $this->stock()->apply(CsvRowSource::fromString($csv));

        self::assertSame(['import_line', 'import_errors', 'Référence', 'Dépôt', 'stock', 'réservé'], $source->headers());
        self::assertSame([[2, ['2 [Québec]', 'x', 'L17', 'Québec', '12', '3'], false, null]], $this->rows($source));
    }

    public function testItRefusesAFileWithoutAPivotedHeader(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('No header is a group, "_" and a field of the pivot.');

        $this->stock()->apply(CsvRowSource::fromString("Référence,Québec_vendu,Québec-stock\nL17,2,3\n"));
    }

    public function testItRefusesAHeaderThatIsAlsoAHeaderOfThePivot(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The header "Stock" is also a header of the pivot.');

        $this->stock()->apply(CsvRowSource::fromString("Stock,Référence,Québec_stock\n1,L17,2\n"));
    }

    public function testTheColumnsThatAreNotPivotedStayInTheirOrderAndAGroupIsTrimmed(): void
    {
        $source = $this->stock()->apply(CsvRowSource::fromString("Référence,Titre,Québec _stock,Lévis_réservé,Lévis_stock\nL17,Nord,,1,4\nL18,Sud,2,  ,\n"));

        self::assertSame(['Référence', 'Titre', 'Dépôt', 'stock', 'réservé'], $source->headers());
        self::assertSame([
            [2, ['L17', 'Nord', 'Lévis', '4', '1'], false, '2 [Lévis]'],
            [3, ['L18', 'Sud', 'Québec', '2', ''], false, '3 [Québec]'],
        ], $this->rows($source));
    }

    public function testARowOfAStackedFileKeepsTheLineOfItsFile(): void
    {
        $stacked = new StackedRowSource([
            new SourceFile('a.csv', CsvRowSource::fromString("Ref,Q_stock\nL1,1\n")),
            new SourceFile('b.csv', CsvRowSource::fromString("Ref,Q_stock\nL2,2\n")),
        ]);

        self::assertSame(['a.csv:2 [Q]', 'b.csv:2 [Q]'], array_column($this->rows($this->stock()->apply($stacked)), 3));
    }

    public function testItRefusesAnyFieldOfThePivotBesidePivotedHeaders(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The header "Réservé" is also a header of the pivot.');

        self::stock()->apply(CsvRowSource::fromString("Réservé,Référence,Québec_stock\n1,L17,2\n"));
    }

    public function testItRefusesTheHeaderOfThePivotBesidePivotedHeaders(): void
    {
        $this->expectException(SourceRefused::class);
        $this->expectExceptionMessageIsOrContains('The header "dépôt" is also a header of the pivot.');

        $this->stock()->apply(CsvRowSource::fromString("dépôt,Référence,Québec_stock\nQ,L17,2\n"));
    }

    public function testItSerialisesAndReadsBack(): void
    {
        $pivot = new Pivot('Dépôt', ['stock', 'réservé'], '-');

        self::assertSame(['header' => 'Dépôt', 'fields' => ['stock', 'réservé'], 'separator' => '-'], $pivot->toArray());
        self::assertEquals($pivot, Pivot::fromArray($pivot->toArray()));
        self::assertSame('_', Pivot::fromArray(['header' => 'D', 'fields' => ['s'], 'separator' => '_'])->separator);
    }

    /**
     * @return iterable<string, array{string, list<string>, string, string}>
     */
    public static function wrongPivots(): iterable
    {
        $fields = 'A pivot has 1 to 64 fields, each with a letter or a digit, distinct from each other and from its header.';
        $header = 'A pivot needs a header with a letter or a digit, and a separator.';

        yield 'blank header' => ['--', ['stock'], '_', $header];
        yield 'no separator' => ['Dépôt', ['stock'], '', $header];
        yield 'no field' => ['Dépôt', [], '_', $fields];
        yield 'blank field' => ['Dépôt', ['stock', '?'], '_', $fields];
        yield 'twice the same field' => ['Dépôt', ['stock', 'STOCK'], '_', $fields];
        yield 'field as the header' => ['Dépôt', ['depot'], '_', $fields];
        yield 'sixty-five fields' => ['Dépôt', array_map(static fn (int $index): string => 'f'.$index, range(1, 65)), '_', $fields];
    }

    /**
     * @param list<string> $fields
     */
    #[DataProvider('wrongPivots')]
    public function testItRefusesAWrongPivot(string $header, array $fields, string $separator, string $message): void
    {
        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Pivot($header, $fields, $separator);
    }

    public function testItAcceptsSixtyFourFields(): void
    {
        self::assertCount(64, new Pivot('Dépôt', array_map(static fn (int $index): string => 'f'.$index, range(1, 64)))->fields);
    }

    public function testItRefusesToReadAPivotWithoutFields(): void
    {
        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains('A pivot has 1 to 64 fields');

        Pivot::fromArray(['header' => 'D', 'fields' => [], 'separator' => '_'], 'p');
    }
}
