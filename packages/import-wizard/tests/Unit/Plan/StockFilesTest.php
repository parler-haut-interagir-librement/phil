<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Plan;

use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Exception\InvalidProfile;
use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Output\RejectedRowsFile;
use Phil\ImportWizard\Plan\CellError;
use Phil\ImportWizard\Plan\ImportPlan;
use Phil\ImportWizard\Plan\ImportPlanner;
use Phil\ImportWizard\Plan\PlannedRow;
use Phil\ImportWizard\Plan\Planning;
use Phil\ImportWizard\Plan\PreviewLine;
use Phil\ImportWizard\Plan\Reason;
use Phil\ImportWizard\Plan\RowRejection;
use Phil\ImportWizard\Plan\TotalCheck;
use Phil\ImportWizard\Plan\TotalRows;
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnMapping;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Profile\Pivot;
use Phil\ImportWizard\Profile\ProfileData;
use Phil\ImportWizard\Profile\Reference;
use Phil\ImportWizard\Profile\Total;
use Phil\ImportWizard\Source\SourceFile;
use Phil\ImportWizard\Source\StackedRowSource;
use Phil\ImportWizard\Tests\Support\MemoryTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stock files of a bookshop: unknown quantities, one row per book and warehouse, the total of a delivery note,
 * several files united.
 */
#[CoversClass(ImportPlanner::class)]
#[CoversClass(Planning::class)]
#[CoversClass(ImportPlan::class)]
#[CoversClass(ImportProfile::class)]
#[CoversClass(ProfileData::class)]
#[CoversClass(Total::class)]
#[CoversClass(TotalCheck::class)]
#[CoversClass(TotalRows::class)]
#[CoversClass(Importer::class)]
#[CoversClass(RejectedRowsFile::class)]
final class StockFilesTest extends TestCase
{
    private static function stock(?Pivot $pivot = null, ?Total $total = null): ImportProfile
    {
        return new ImportProfile('stock', [
            new Column('reference', required: true, aliases: ['référence', 'ref']),
            new Column('warehouse', required: true, aliases: ['dépôt']),
            new Column('collection'),
            new Column('quantity', ColumnType::Integer, aliases: ['quantité', 'stock'], missing: ['ND']),
            new Column('reserved', ColumnType::Integer, aliases: ['réservé'], missing: ['ND']),
        ], ['reference', 'warehouse'], [], null, $pivot, $total);
    }

    private function plan(string $csv, ImportProfile $profile, MemoryTarget $target = new MemoryTarget('stock')): ImportPlan
    {
        return new ImportPlanner()->plan(CsvRowSource::fromString($csv), $profile, $target);
    }

    /**
     * @return list<array{int, string, array<string, mixed>, list<string>, string|null}>
     */
    private function rows(ImportPlan $plan): array
    {
        return array_map(static fn (PlannedRow $row): array => [$row->line, $row->key->toString(), $row->values, $row->unknown, $row->origin?->describe()], $plan->rows);
    }

    public function testNdIsAnUnknownQuantityButACollectionCode(): void
    {
        $plan = $this->plan("Référence,Dépôt,Collection,Quantité\nL17,Québec,ND,nd\nL18,Québec,ND,0\n", self::stock());

        self::assertSame([
            [2, '["L17","Québec"]', ['reference' => 'L17', 'warehouse' => 'Québec', 'collection' => 'ND'], ['quantity'], null],
            [3, '["L18","Québec"]', ['reference' => 'L18', 'warehouse' => 'Québec', 'collection' => 'ND', 'quantity' => 0], [], null],
        ], $this->rows($plan));
        self::assertFalse($plan->rows[0]->has('quantity'));
        self::assertSame([['quantity'], []], array_map(static fn (PreviewLine $line): array => $line->unknown, $plan->preview()));
    }

    public function testARequiredColumnMarkedUnknownIsRefused(): void
    {
        $profile = new ImportProfile('stock', [new Column('reference', required: true, missing: ['?'])], ['reference']);
        $plan = new ImportPlanner()->plan(CsvRowSource::fromString("reference\n?\n"), $profile, new MemoryTarget('stock'));

        self::assertEquals([new CellError('reference', Reason::Unknown)], $plan->rejections[0]->errors);
        self::assertSame('reference: is marked unknown, and is required', $plan->describe($plan->rejections[0]->errors[0]));
    }

    public function testThePivotOfTheProfileReadsOneRowPerBookAndWarehouse(): void
    {
        $profile = self::stock(new Pivot('Dépôt', ['stock', 'réservé']));
        $plan = $this->plan("Référence,Québec_stock,Lévis_réservé,Lévis_stock,Québec_réservé\nL17,12,1,4,3\n", $profile);

        self::assertSame(['Référence', 'Dépôt', 'stock', 'réservé'], $plan->headers);
        self::assertSame([
            [2, '["L17","Québec"]', ['reference' => 'L17', 'warehouse' => 'Québec', 'quantity' => 12, 'reserved' => 3], [], '2 [Québec]'],
            [3, '["L17","Lévis"]', ['reference' => 'L17', 'warehouse' => 'Lévis', 'quantity' => 4, 'reserved' => 1], [], '2 [Lévis]'],
        ], $this->rows($plan));
        self::assertSame(['2 [Québec]', '2 [Lévis]'], array_map(static fn (PreviewLine $line): ?string => $line->origin?->describe(), $plan->preview()));
    }

    public function testTheSumOfTheRowsWrittenIsComparedWithTheTotalOfTheDeliveryNote(): void
    {
        $profile = self::stock(null, new Total('quantity', 'Total des exemplaires'));
        $note = "Référence,Dépôt,Quantité\nL1,Q,12\nL2,Q,%d\nL3,Q,4\n,TOTAL DES EXEMPLAIRES, 26 \n";
        $short = $this->plan(\sprintf($note, 8), $profile);
        $fixed = $this->plan(\sprintf($note, 10), $profile);

        self::assertEquals(new TotalCheck('quantity', 24, 26, 5), $short->total);
        self::assertSame(2, $short->total?->difference());
        self::assertFalse($short->total->matches());
        self::assertSame(0, $fixed->total?->difference());
        self::assertTrue($fixed->total->matches());
        self::assertCount(3, $short->rows);
        self::assertCount(3, $fixed->preview());
        self::assertSame([], $short->rejections);
        self::assertNotSame($short->fingerprint, $fixed->fingerprint);
    }

    public function testTheTotalIsReadInTheFirstColumnToo(): void
    {
        $plan = $this->plan("Quantité,Référence,Dépôt\n12,L1,Q\n13,Total,\n", self::stock(null, new Total('quantity', 'Total')));

        self::assertEquals(new TotalCheck('quantity', 12, 13, 3), $plan->total);
    }

    public function testTheTotalSumsOnlyTheRowsWrittenAndASecondTotalRowIsRefused(): void
    {
        $profile = self::stock(null, new Total('quantity', 'Total'));
        $plan = $this->plan("Référence,Dépôt,Quantité\nL1,Q,12\nL2,Q,x\nL3,Q,ND\nL4,Q,\nTotal,,12\ntotal,,99\n", $profile);

        self::assertEquals(new TotalCheck('quantity', 12, 12, 6), $plan->total);
        self::assertSame([3, 7], array_column($plan->rejections, 'line'));
        self::assertEquals([new CellError(null, Reason::SecondTotal, null, 6)], $plan->rejections[1]->errors);
    }

    public function testATotalIsDeclaredOnlyByAWholeNumberOfItsColumn(): void
    {
        $total = new Total('quantity', 'Total');

        self::assertEquals(new TotalCheck('quantity', 1, null, 3), $this->plan("Référence,Dépôt,Quantité\nL1,Q,1\nTotal,,beaucoup\n", self::stock(null, $total))->total);
        self::assertEquals(new TotalCheck('quantity', 0, null, 3), $this->plan("Référence,Dépôt\nL1,Q\nTotal,Q\n", self::stock(null, $total))->total);
        self::assertEquals(new TotalCheck('quantity', 1), $this->plan("Référence,Dépôt,Quantité\nL1,Q,1\n", self::stock(null, $total))->total);
        self::assertNull($this->plan("Référence,Dépôt,Quantité\nTotal,Q,1\n", self::stock())->total);
        self::assertNull(new TotalCheck('quantity', 1)->difference());
        self::assertSame(-3, new TotalCheck('quantity', 4, 1)->difference());
    }

    public function testTheFingerprintChangesWithTheTotal(): void
    {
        $plan = static fn (?TotalCheck $total): string => new ImportPlan(self::stock(), [], new ColumnMapping(), [], [], [], [], $total)->fingerprint;
        $fingerprints = [
            $plan(null),
            $plan(new TotalCheck('quantity', 24, 26, 5)),
            $plan(new TotalCheck('quantity', 25, 26, 5)),
            $plan(new TotalCheck('quantity', 24, 25, 5)),
            $plan(new TotalCheck('quantity', 24, 26, 6)),
        ];

        self::assertSame($fingerprints, array_values(array_unique($fingerprints)));
    }

    public function testTwoStockFilesKeepTheirWarehouseAndFileUpToTheRejectedRows(): void
    {
        $source = new StackedRowSource([
            new SourceFile('stock-quebec.csv', CsvRowSource::fromString("Référence,Quantité\nL17,12\n"), ['Dépôt' => 'Québec']),
            new SourceFile('stock-levis.csv', CsvRowSource::fromString("Quantité,Référence\n4,L17\nbeaucoup,L18\n"), ['Dépôt' => 'Lévis']),
        ]);
        $plan = new ImportPlanner()->plan($source, self::stock(), new MemoryTarget('stock'));

        self::assertSame([
            [2, '["L17","Québec"]', ['reference' => 'L17', 'quantity' => 12, 'warehouse' => 'Québec'], [], 'stock-quebec.csv:2'],
            [3, '["L17","Lévis"]', ['reference' => 'L17', 'quantity' => 4, 'warehouse' => 'Lévis'], [], 'stock-levis.csv:2'],
        ], $this->rows($plan));
        self::assertSame('stock-levis.csv:3', $plan->rejections[0]->origin?->describe());
        self::assertSame('stock-levis.csv:3', $plan->preview()[2]->origin?->describe());
        self::assertStringContainsString("\r\nstock-levis.csv:3,Quantité: is not a whole number,L18,beaucoup,Lévis\r\n", RejectedRowsFile::csv($plan));

        $target = new MemoryTarget('stock', refuse: ['["L17","Lévis"]' => [CellError::refusedByTarget(null, 'closed')]]);
        $result = new Importer()->commit($plan, $target);

        self::assertSame('stock-levis.csv:2', $result->rejections[0]->origin?->describe());
    }

    public function testARowReferringToARefusedRowKeepsItsOrigin(): void
    {
        $profile = new ImportProfile('unit', [new Column('code', required: true), new Column('parent', reference: new Reference('unit'))], ['code']);
        $source = new StackedRowSource([new SourceFile('units.csv', CsvRowSource::fromString("code,parent\nA,\nB,A\n"))]);
        $plan = new ImportPlanner()->plan($source, $profile, new MemoryTarget('unit'));
        $result = new Importer()->commit($plan, new MemoryTarget('unit', refuse: ['["A"]' => [CellError::refusedByTarget(null, 'closed')]]));

        self::assertSame(['units.csv:2', 'units.csv:3'], array_map(static fn (RowRejection $rejection): ?string => $rejection->origin?->describe(), $result->rejections));
    }

    public function testThePivotAndTheTotalAreKeptInTheProfile(): void
    {
        $profile = self::stock(new Pivot('Dépôt', ['stock']), new Total('quantity', 'Total'));
        $data = $profile->toArray();

        self::assertSame(['header' => 'Dépôt', 'fields' => ['stock'], 'separator' => '_'], $data['pivot']);
        self::assertSame(['column' => 'quantity', 'label' => 'Total'], $data['total']);
        self::assertEquals($profile, ImportProfile::fromJson($profile->toJson()));
        self::assertEquals($profile->pivot, $profile->withMapping($profile->mapping ?? new ColumnMapping())->pivot);
        self::assertEquals($profile->total, $profile->withMapping(new ColumnMapping())->total);

        $plain = self::stock();

        self::assertNull($plain->toArray()['pivot']);
        self::assertNull($plain->toArray()['total']);
        self::assertEquals($plain, ImportProfile::fromArray([...$plain->toArray(), 'pivot' => null, 'total' => null]));
    }

    public function testATotalSumsAWholeNumberColumnOfTheProfile(): void
    {
        foreach (['collection', 'nothing'] as $column) {
            try {
                self::stock(null, new Total($column, 'Total'));
                self::fail('The total of a column that is not a whole number is refused.');
            } catch (InvalidProfile $invalid) {
                self::assertSame(\sprintf('The total of "stock" sums "%s", which must be a whole-number column.', $column), $invalid->getMessage());
            }
        }

        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains('The label of a total needs a letter or a digit.');
        new Total('quantity', ' -- ');
    }

    public function testAPivotOrATotalThatIsNotAnObjectIsRefused(): void
    {
        $data = self::stock()->toArray();

        foreach (['pivot', 'total'] as $key) {
            try {
                ImportProfile::fromArray([...$data, $key => 'yes']);
                self::fail('A pivot or a total that is not an object is refused.');
            } catch (InvalidProfile $invalid) {
                self::assertSame(\sprintf('The field "profile.%s" must be an object.', $key), $invalid->getMessage());
            }
        }

        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains('The field "profile.total.label" must be a text.');
        ImportProfile::fromArray([...$data, 'total' => ['column' => 'quantity']]);
    }

    public function testThePivotPathIsNamedWhenItIsWrong(): void
    {
        $this->expectException(InvalidProfile::class);
        $this->expectExceptionMessageIsOrContains('A pivot has 1 to 64 fields');

        ImportProfile::fromArray([...self::stock()->toArray(), 'pivot' => ['header' => 'D', 'fields' => [], 'separator' => '_']]);
    }
}
