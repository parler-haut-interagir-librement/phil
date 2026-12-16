<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Tests\Unit;

use Phil\Spreadsheet\CellRange;
use Phil\Spreadsheet\DefinedName;
use Phil\Spreadsheet\DefinedNames;
use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\ReadLimits;
use Phil\Spreadsheet\Tests\Support\TemporaryFiles;
use Phil\Spreadsheet\Tests\Support\Workbooks;
use Phil\Spreadsheet\Xlsx\XlsxReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DefinedName::class)]
#[CoversClass(DefinedNames::class)]
#[CoversClass(CellRange::class)]
#[CoversClass(XlsxReader::class)]
final class DefinedNamesTest extends TestCase
{
    use TemporaryFiles;

    /**
     * An order template whose billing sheet comes first, each sheet naming its own `Adresse`.
     */
    private function template(string $names): string
    {
        return $this->zip('commande.xlsx', Workbooks::xlsx('', [
            'xl/workbook.xml' => '<?xml version="1.0"?><workbook xmlns="'.Workbooks::MAIN.'" xmlns:r="'.Workbooks::RELATIONSHIPS.'">'
                .'<sheets><sheet name="Facturation" sheetId="2" r:id="rId2"/><sheet name="Livraison" sheetId="1" r:id="rId1"/></sheets>'
                .'<definedNames>'.$names.'</definedNames></workbook>',
        ]));
    }

    public function testEachSheetFindsItsOwnNameBeforeTheWorkbooks(): void
    {
        $names = new XlsxReader()->definedNames($this->template(
            '<definedName name="_xlnm.Print_Titles" localSheetId="0" hidden="1">Facturation!$1:$1</definedName>'
            .'<definedName name="Adresse" localSheetId="1">Livraison!$B$6</definedName>'
            .'<definedName name="Adresse" localSheetId="0">Facturation!$B$4</definedName>'
            .'<definedName name="Adresse">Livraison!$Z$1</definedName>'
            .'<definedName name="Total" hidden="false">\'Feuille d\'\'été\'!$C$1:$C$9</definedName>',
        ));

        self::assertCount(5, $names);
        self::assertSame(['_xlnm.Print_Titles', 'Adresse', 'Adresse', 'Adresse', 'Total'], array_map(static fn (DefinedName $name): string => $name->name, iterator_to_array($names)));

        $delivery = $names->find('adresse', 'livraison');
        self::assertNotNull($delivery);
        self::assertSame(['Livraison', 'Livraison!$B$6', 'Livraison', 'B6', false], [$delivery->sheet, $delivery->reference, $delivery->referencedSheet(), $delivery->range()?->reference(), $delivery->hidden]);

        $billing = $names->find('ADRESSE', 'Facturation');
        self::assertSame(['Facturation', 'B4'], [$billing?->sheet, $billing?->range()?->reference()]);

        self::assertSame('Livraison!$Z$1', $names->find('Adresse')?->reference);
        self::assertSame('Livraison!$Z$1', $names->find('Adresse', 'Résumé')?->reference);

        $total = $names->find('total', 'Livraison');
        self::assertSame([null, "Feuille d'été", 'C1:C9', false], [$total?->sheet, $total?->referencedSheet(), $total?->range()?->reference(), $total?->hidden]);

        $titles = $names->find('_XLNM.PRINT_TITLES', 'Facturation');
        self::assertSame([true, null, null], [$titles?->hidden, $titles?->referencedSheet(), $titles?->range()]);
        self::assertNull($names->find('_xlnm.Print_Titles'));
        self::assertNull($names->find('_xlnm.Print_Titles', 'Livraison'));
        self::assertNull($names->find('Inconnu', 'Livraison'));
    }

    public function testTheFirstOfTwoNamesOfTheWorkbookIsFound(): void
    {
        $names = new DefinedNames([new DefinedName('Taux', 'A!$A$1'), new DefinedName('Taux', 'B!$A$1'), new DefinedName('Taux', 'C!$A$1', 'C')]);

        self::assertSame('A!$A$1', $names->find('Taux', 'B')?->reference);
        self::assertSame('C!$A$1', $names->find('Taux', 'C')?->reference);
        self::assertCount(0, new DefinedNames());
        self::assertFalse(new DefinedName('Taux', 'A!$A$1')->hidden);
    }

    public function testNamesAndSheetsAreComparedWithoutRegardToTheCaseOfTheirAccents(): void
    {
        $names = new DefinedNames([new DefinedName('Échéance', 'Été!$B$2', 'Été'), new DefinedName('ÉTÉ', 'Été!$C$2')]);

        self::assertSame('Été!$B$2', $names->find('ÉCHÉANCE', 'ÉTÉ')?->reference);
        self::assertSame('Été!$B$2', $names->find('échéance', 'été')?->reference);
        self::assertSame('Été!$C$2', $names->find('été')?->reference);
    }

    public function testASheetIsFoundByItsPositionWrittenWithLeadingZeros(): void
    {
        self::assertSame('Livraison', new XlsxReader()->definedNames($this->template('<definedName name="Adresse" localSheetId="01">Livraison!$B$6</definedName>'))->find('Adresse', 'Livraison')?->sheet);
    }

    public function testANameWithoutItsNameIsRefused(): void
    {
        $path = $this->template('<definedName localSheetId="0">Livraison!$B$6</definedName>');

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('has a defined name without its name');

        new XlsxReader()->definedNames($path);
    }

    public function testTheNameOfARefusalIsCutToAHundredCharacters(): void
    {
        $path = $this->template('<definedName name="'.str_repeat('é', 101).'" localSheetId="9">Livraison!$B$6</definedName>');

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('gives the name "'.str_repeat('é', 100).'" to a sheet');

        new XlsxReader()->definedNames($path);
    }

    public function testTheNamesOfAWorkbookAreBounded(): void
    {
        $path = $this->template('<definedName name="Adresse">Livraison!$B$6</definedName><definedName name="Total">Facturation!$C$9</definedName>');

        self::assertCount(2, new XlsxReader(new ReadLimits(maxDefinedNames: 2))->definedNames($path));

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('The number of defined names goes over the limit of 1.');

        new XlsxReader(new ReadLimits(maxDefinedNames: 1))->definedNames($path);
    }

    public function testAWorkbookWithoutNamesHasNone(): void
    {
        self::assertCount(0, new XlsxReader()->definedNames($this->zip('book.xlsx', Workbooks::xlsx(''))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingSheets(): iterable
    {
        yield 'past the sheets' => ['2'];
        yield 'not a number' => ['first'];
        yield 'negative' => ['-1'];
        yield 'too long' => ['000001'];
        yield 'line break' => ['0&#10;'];
    }

    #[DataProvider('missingSheets')]
    public function testANameOfASheetTheWorkbookDoesNotHaveIsRefused(string $position): void
    {
        $path = $this->template('<definedName name="Adresse" localSheetId="'.$position.'">Livraison!$B$6</definedName>');

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('gives the name "Adresse" to a sheet it does not have');

        new XlsxReader()->definedNames($path);
    }

    /**
     * @return iterable<string, array{string, string|null, string|null}>
     */
    public static function references(): iterable
    {
        yield 'plain sheet' => ['Feuil1!A1', 'Feuil1', 'A1'];
        yield 'absolute range' => ['Feuil1!$A$1:$B$2', 'Feuil1', 'A1:B2'];
        yield 'quoted sheet' => ["'Mon inventaire'!\$B\$3", 'Mon inventaire', 'B3'];
        yield 'doubled apostrophe' => ["'a''b'!A1", "a'b", 'A1'];
        yield 'accented sheet' => ['Été!A1', 'Été', 'A1'];
        yield 'deleted reference' => ['Feuil1!#REF!', null, null];
        yield 'deleted sheet' => ['#REF!$A$1', null, null];
        yield 'error' => ['#REF!', null, null];
        yield 'another workbook' => ['[1]Feuil1!$A$1', null, null];
        yield 'no sheet' => ['$A$1', null, null];
        yield 'whole rows' => ['Feuil1!$1:$1', null, null];
        yield 'two ranges' => ['Feuil1!A1,Feuil1!B2', null, null];
        yield 'formula' => ['SUM(Feuil1!A1:A3)', null, null];
        yield 'constant' => ['0.15', null, null];
        yield 'unquoted space' => ['Mon inventaire!A1', null, null];
        yield 'empty quoted sheet' => ["''!A1", null, null];
        yield 'unclosed quote' => ["'Feuil1!A1", null, null];
        yield 'leading minus' => ['-Feuil1!A1', null, null];
        yield 'line break' => ["Feuil1!A1\n", null, null];
        yield 'trailing bang' => ['Feuil1!A1!', null, null];
    }

    #[DataProvider('references')]
    public function testANameRefersToTheCellsOfASheet(string $reference, ?string $sheet, ?string $range): void
    {
        $name = new DefinedName('Champ', $reference);

        self::assertSame($sheet, $name->referencedSheet());
        self::assertSame($range, $name->range()?->reference());
    }
}
