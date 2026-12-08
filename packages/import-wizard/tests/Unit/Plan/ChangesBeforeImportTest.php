<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Plan;

use DateTimeImmutable;
use Phil\ImportWizard\Contract\KeyLookup;
use Phil\ImportWizard\Csv\CsvRowSource;
use Phil\ImportWizard\Lms\LmsProfiles;
use Phil\ImportWizard\Plan\FieldChange;
use Phil\ImportWizard\Plan\ImportPlan;
use Phil\ImportWizard\Plan\ImportPlanner;
use Phil\ImportWizard\Plan\NewColumn;
use Phil\ImportWizard\Plan\Planning;
use Phil\ImportWizard\Plan\PreviewLine;
use Phil\ImportWizard\Plan\RowAction;
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnMapping;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Tests\Support\MemoryTarget;
use Phil\ImportWizard\Tests\Support\RecordedValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The columns a file adds or drops and the fields its updates change, shown before the import.
 */
#[CoversClass(ImportPlanner::class)]
#[CoversClass(Planning::class)]
#[CoversClass(NewColumn::class)]
#[CoversClass(FieldChange::class)]
#[CoversClass(ColumnMapping::class)]
final class ChangesBeforeImportTest extends TestCase
{
    private const array PEOPLE_MAPPING = [
        ['header' => 'Email', 'column' => 'email'],
        ['header' => 'First name', 'column' => 'given_name'],
        ['header' => 'Last name', 'column' => 'family_name'],
    ];

    private function plan(string $csv, ImportProfile $profile, KeyLookup $lookup, ?ColumnMapping $mapping = null): ImportPlan
    {
        return new ImportPlanner()->plan(CsvRowSource::fromString($csv), $profile, $lookup, $mapping);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function people(int $count): array
    {
        $records = [];

        for ($i = 1; $i <= $count; ++$i) {
            $records['["p'.$i.'@example.org"]'] = ['email' => 'p'.$i.'@example.org', 'given_name' => 'Given'.$i, 'family_name' => 'Family'.$i];
        }

        return $records;
    }

    public function testAColumnTheSupplierAddsIsShownOnceWithItsValuesAndOnlyTheFieldThatChanged(): void
    {
        $records = $this->people(100);
        $lookup = new RecordedValues([LmsProfiles::PERSON => $records]);
        $profile = LmsProfiles::people()->withMapping(new ColumnMapping(self::PEOPLE_MAPPING));
        $csv = "Email,First name,Last name,Collection\n";

        for ($i = 100; $i >= 1; --$i) {
            $csv .= 'p'.$i.'@example.org,'.(42 === $i ? 'Changed' : 'Given'.$i).',Family'.$i.',Fall '.($i % 2)."\n";
        }

        $plan = $this->plan($csv, $profile, $lookup);

        self::assertEquals([new NewColumn('Collection', 3, null, ['Fall 0', 'Fall 1'])], $plan->newColumns);
        self::assertSame([], $plan->goneHeaders);
        self::assertSame(100, $plan->updates());
        self::assertSame(99, $plan->unchanged());

        $changed = array_values(array_filter($plan->preview(), static fn (PreviewLine $line): bool => [] !== $line->changes));

        self::assertCount(1, $changed);
        self::assertSame(60, $changed[0]->line);
        self::assertSame(RowAction::Update, $changed[0]->action);
        self::assertEquals([new FieldChange('given_name', 'Given42', 'Changed')], $changed[0]->changes);
    }

    public function testAHeaderTheReplayedMappingDoesNotNameIsNewWithTheColumnGuessedForIt(): void
    {
        $profile = LmsProfiles::people()->withMapping(new ColumnMapping(self::PEOPLE_MAPPING));
        $plan = $this->plan("Email,First name,Last name,Unit,Locale\na@example.org,A,B,,fr\nb@example.org,C,D,,en\n", $profile, new MemoryTarget('person', ['organisational-unit' => []]));

        self::assertEquals([new NewColumn('Unit', 3, 'unit_code', []), new NewColumn('Locale', 4, 'locale', ['fr', 'en'])], $plan->newColumns);
    }

    public function testEveryHeaderOfAFirstFileIsNew(): void
    {
        $plan = $this->plan("Email,First name,Last name\na@example.org,A,B\n", LmsProfiles::people(), new MemoryTarget('person'));

        self::assertSame(['Email', 'First name', 'Last name'], array_map(static fn (NewColumn $column): string => $column->header, $plan->newColumns));
        self::assertSame([0, 1, 2], array_map(static fn (NewColumn $column): int => $column->position, $plan->newColumns));
        self::assertSame(['email', 'given_name', 'family_name'], array_map(static fn (NewColumn $column): ?string => $column->column, $plan->newColumns));
    }

    public function testTheMappingGivenIsTheOneReplayed(): void
    {
        $mapping = new ColumnMapping([...self::PEOPLE_MAPPING, ['header' => 'Notes', 'column' => 'external_id']]);
        $plan = $this->plan("E-mail,Prénom,Last name,Extra\na@example.org,A,B,x\n", LmsProfiles::people()->withMapping(new ColumnMapping(self::PEOPLE_MAPPING)), new MemoryTarget('person'), $mapping);

        self::assertEquals([new NewColumn('Prénom', 1, 'given_name', ['A']), new NewColumn('Extra', 3, null, ['x'])], $plan->newColumns);
        self::assertSame(['First name', 'Notes'], $plan->goneHeaders);
    }

    public function testAHeaderFoundFoldedIsNeitherNewNorGone(): void
    {
        $plan = $this->plan("email,FIRST NAME,last-name\na@example.org,A,B\n", LmsProfiles::people()->withMapping(new ColumnMapping(self::PEOPLE_MAPPING)), new MemoryTarget('person'));

        self::assertSame([], $plan->newColumns);
        self::assertSame([], $plan->goneHeaders);
    }

    public function testTheSamplesAreTheFirstThreeDistinctCellsThatAreNotBlankTrimmedRefusedRowsIncluded(): void
    {
        $csv = "Email,First name,Last name,Note,Empty\n"
            ."not-an-email,A,B,  one ,\n"
            ."\n"
            ."b@example.org,A,B,,\n"
            ."c@example.org,A,B,one,\n"
            ."d@example.org,A,B,two,\n"
            ."e@example.org,A,B\n"
            ."f@example.org,A,B,three,\n"
            ."g@example.org,A,B,four,\n";
        $plan = $this->plan($csv, LmsProfiles::people()->withMapping(new ColumnMapping(self::PEOPLE_MAPPING)), new MemoryTarget('person'));

        self::assertEquals([new NewColumn('Note', 3, null, ['one', 'two', 'three']), new NewColumn('Empty', 4, null, [])], $plan->newColumns);
        self::assertSame(3, NewColumn::SAMPLES);
    }

    public function testTheValuesAreComparedAsTextAnEmptyTextAsAnEmptyField(): void
    {
        $profile = new ImportProfile('item', [
            new Column('code', required: true),
            new Column('name'),
            new Column('active', ColumnType::Boolean),
            new Column('since', ColumnType::Date),
            new Column('stock', ColumnType::Integer),
            new Column('note'),
            new Column('label'),
        ], ['code']);
        $lookup = new RecordedValues(['item' => ['["a"]' => [
            'name' => '',
            'active' => true,
            'since' => new DateTimeImmutable('2026-01-02 15:00'),
            'stock' => '7',
            'note' => 'kept',
            'label' => 'old',
        ]]]);
        $plan = $this->plan("code,name,active,since,stock,note,label,colour\na,,yes,2026-01-02,7,,new,red\n", $profile, $lookup);

        self::assertEquals([new FieldChange('note', 'kept', null), new FieldChange('label', 'old', 'new')], $plan->rows[0]->changes);
    }

    public function testOnlyTheUpdatesAreComparedInChunksAndARecordNotGivenIsNotCompared(): void
    {
        $records = $this->people(Planning::LOOKUP_CHUNK + 2);
        $lookup = new RecordedValues([LmsProfiles::PERSON => $records], ['["p2@example.org"]'], ['["new@example.org"]' => ['given_name' => 'X']]);
        $csv = "Email,First name,Last name\nnew@example.org,N,N\n";

        for ($i = 1; $i <= Planning::LOOKUP_CHUNK + 1; ++$i) {
            $csv .= 'p'.$i.'@example.org,Given'.$i.',Family'.$i."\n";
        }

        $plan = $this->plan($csv, LmsProfiles::people(), $lookup);

        self::assertSame([500, 1], array_map(static fn (array $asked): int => \count($asked[1]), $lookup->asked));
        self::assertSame([LmsProfiles::PERSON, LmsProfiles::PERSON], array_column($lookup->asked, 0));
        self::assertNotContains('["new@example.org"]', [...$lookup->asked[0][1], ...$lookup->asked[1][1]]);
        self::assertSame('["p501@example.org"]', $lookup->asked[1][1][0]);
        self::assertSame(RowAction::Create, $plan->rows[0]->action);
        self::assertNull($plan->rows[0]->changes);
        self::assertSame([], $plan->rows[1]->changes);
        self::assertNull($plan->rows[2]->changes);
        self::assertSame([], $plan->rows[501]->changes);
        self::assertSame(Planning::LOOKUP_CHUNK, $plan->unchanged());
    }

    public function testNoValuesAreAskedWithoutAnUpdate(): void
    {
        $lookup = new RecordedValues([LmsProfiles::PERSON => []]);
        $plan = $this->plan("Email,First name,Last name\na@example.org,A,B\n", LmsProfiles::people(), $lookup);

        self::assertSame([], $lookup->asked);
        self::assertNull($plan->rows[0]->changes);
    }

    public function testALookupThatCannotTellTheValuesLeavesTheChangesUnknown(): void
    {
        $plan = $this->plan("Email,First name,Last name\na@example.org,A,B\n", LmsProfiles::people(), new MemoryTarget('person', ['person' => ['["a@example.org"]']]));

        self::assertSame(RowAction::Update, $plan->rows[0]->action);
        self::assertNull($plan->rows[0]->changes);
        self::assertSame(0, $plan->unchanged());
    }

    public function testTheHeadersOfAMappingAFileLacksEvenFolded(): void
    {
        $mapping = new ColumnMapping(self::PEOPLE_MAPPING);

        self::assertSame(['First name'], $mapping->absentFrom(['EMAIL', 'Last-Name', 'Prénom']));
        self::assertSame([], $mapping->absentFrom(['Email', 'First name', 'Last name']));
        self::assertSame(['Email', 'First name', 'Last name'], $mapping->absentFrom([]));
    }
}
