<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use Phil\OpenData\Dataset;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;
use Phil\OpenData\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Dataset::class)]
final class DatasetTest extends TestCase
{
    public function testANonPersonalDatasetKeepsWhatItIsGiven(): void
    {
        $fields = [new Field('item', FieldType::String, 'Item'), new Field('amount', FieldType::Number, 'Amount')];
        $dataset = Dataset::nonPersonal('budget-2026', 'Budget 2026', 'The budget voted for 2026.', Licence::CcBy, 'City of Rimouski', $fields, ['budget', 'finances']);

        self::assertSame('budget-2026', $dataset->id);
        self::assertSame('Budget 2026', $dataset->title);
        self::assertSame('The budget voted for 2026.', $dataset->description);
        self::assertSame(Licence::CcBy, $dataset->licence);
        self::assertSame('City of Rimouski', $dataset->publisher);
        self::assertSame($fields, $dataset->fields);
        self::assertSame(['budget', 'finances'], $dataset->keywords);
        self::assertSame(Source::NonPersonal, $dataset->source);
        self::assertNull($dataset->anonymizationId);
        self::assertNull($dataset->countField);
        self::assertSame(Dataset::DEFAULT_THRESHOLD, $dataset->threshold);
        self::assertFalse($dataset->isAggregate());
        self::assertSame($fields, $dataset->dimensions());
    }

    public function testAnAggregatePutsItsCountLast(): void
    {
        $region = new Field('region', FieldType::String, 'Region');
        $year = new Field('year', FieldType::Integer, 'Year');
        $count = new Field('members', FieldType::Integer, 'Members');
        $dataset = Dataset::aggregate('members-by-region', 'Members by region', 'How many members live in each region.', Licence::Cc0, 'The club', [$region, $year], $count, 'anon-7', 10, ['members']);

        self::assertSame([$region, $year, $count], $dataset->fields);
        self::assertSame([$region, $year], $dataset->dimensions());
        self::assertSame(Source::PersonalInformation, $dataset->source);
        self::assertSame('anon-7', $dataset->anonymizationId);
        self::assertSame('members', $dataset->countField);
        self::assertSame(10, $dataset->threshold);
        self::assertSame(['members'], $dataset->keywords);
        self::assertTrue($dataset->isAggregate());
    }

    public function testAnAggregateMayHaveNoDimension(): void
    {
        $dataset = Dataset::aggregate('members', 'Members', 'How many members.', Licence::Cc0, 'The club', [], new Field('members', FieldType::Integer, 'Members'), 'anon-7');

        self::assertSame([], $dataset->dimensions());
        self::assertSame(Dataset::DEFAULT_THRESHOLD, $dataset->threshold);
        self::assertSame([], $dataset->keywords);
    }

    public function testAnAggregateAcceptsTheMinimumThreshold(): void
    {
        self::assertSame(3, $this->aggregate(threshold: Dataset::MIN_THRESHOLD)->threshold);
    }

    public function testAnAggregateRefusesAThresholdUnderTheMinimum(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the threshold of an aggregate is at least 3.');

        $this->aggregate(threshold: 2);
    }

    public function testAnAggregateCountsWithAnInteger(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the count of an aggregate is an integer field.');

        Dataset::aggregate('members', 'Members', 'How many.', Licence::Cc0, 'The club', [], new Field('members', FieldType::Number, 'Members'), 'anon-7');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedAnonymizationIds(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => ['anon 7'];
        yield 'line break' => ["anon-7\n"];
        yield 'too long' => [str_repeat('a', 256)];
    }

    #[DataProvider('refusedAnonymizationIds')]
    public function testAnAggregateNamesItsLineOfTheRegister(string $anonymizationId): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the identifier of a line of the register of anonymizations holds 1 to 255 printable characters, without spaces.');

        $this->aggregate(anonymizationId: $anonymizationId);
    }

    public function testItAcceptsTheLongestAnonymizationId(): void
    {
        self::assertSame(255, \strlen((string) $this->aggregate(anonymizationId: str_repeat('a', 255))->anonymizationId));
        self::assertSame(255, mb_strlen((string) $this->aggregate(anonymizationId: str_repeat('é', 255))->anonymizationId));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIds(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Budget'];
        yield 'leading hyphen' => ['-budget'];
        yield 'double hyphen' => ['budget--2026'];
        yield 'underscore' => ['budget_2026'];
        yield 'trailing newline' => ["budget\n"];
        yield 'too long' => [str_repeat('a', 101)];
    }

    #[DataProvider('refusedIds')]
    public function testItRefusesAnId(string $id): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: a dataset id holds 1 to 100 lowercase letters and digits, in words joined by hyphens.');

        $this->nonPersonal(id: $id);
    }

    public function testItAcceptsTheLongestId(): void
    {
        self::assertSame(100, \strlen($this->nonPersonal(id: str_repeat('a', 100))->id));
    }

    /**
     * @return iterable<string, array{array{title?: string, description?: string, publisher?: string, keywords?: list<string>}, string}>
     */
    public static function refusedTexts(): iterable
    {
        yield 'empty title' => [['title' => ''], 'a title holds 1 to 200 characters'];
        yield 'long title' => [['title' => str_repeat('a', 201)], 'a title holds 1 to 200 characters'];
        yield 'padded title' => [['title' => 'Budget '], 'a title holds 1 to 200 characters'];
        yield 'title with a bell' => [['title' => "Bud\x07get"], 'a title holds 1 to 200 characters'];
        yield 'empty description' => [['description' => ''], 'a description holds 1 to 5000 characters'];
        yield 'long description' => [['description' => str_repeat('a', 5_001)], 'a description holds 1 to 5000 characters'];
        yield 'description with a delete' => [['description' => "a\x7Fb"], 'a description holds 1 to 5000 characters'];
        yield 'empty publisher' => [['publisher' => ''], 'a publisher holds 1 to 200 characters'];
        yield 'long publisher' => [['publisher' => str_repeat('a', 201)], 'a publisher holds 1 to 200 characters'];
        yield 'empty keyword' => [['keywords' => ['budget', '']], 'a keyword holds 1 to 100 characters'];
        yield 'long keyword' => [['keywords' => [str_repeat('a', 101)]], 'a keyword holds 1 to 100 characters'];
    }

    /**
     * @param array{title?: string, description?: string, publisher?: string, keywords?: list<string>} $arguments
     */
    #[DataProvider('refusedTexts')]
    public function testItRefusesAText(array $arguments, string $expected): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: '.$expected.', without control characters or spaces around them.');

        $this->nonPersonal(...$arguments);
    }

    public function testItAcceptsLinesAndTabsInTheLongestDescription(): void
    {
        $start = "First paragraph.\n\n\tSecond";
        $description = $start.str_repeat('é', 5_000 - mb_strlen($start));

        self::assertSame(5_000, mb_strlen($description));
        self::assertSame($description, $this->nonPersonal(description: $description)->description);
        self::assertSame(200, mb_strlen($this->nonPersonal(title: str_repeat('é', 200), publisher: str_repeat('é', 200))->title));
        self::assertSame([str_repeat('a', 100)], $this->nonPersonal(keywords: [str_repeat('a', 100)])->keywords);
    }

    public function testItHasAField(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: a dataset has at least one field.');

        $this->nonPersonal(fields: []);
    }

    public function testItsFieldsHaveDistinctNames(): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: the fields of a dataset have distinct names.');

        $this->nonPersonal(fields: [new Field('item', FieldType::String, 'Item'), new Field('item', FieldType::Number, 'Item again')]);
    }

    /**
     * @param list<Field>|null $fields
     * @param list<string>     $keywords
     */
    private function nonPersonal(string $id = 'budget', string $title = 'Budget', string $description = 'The budget.', string $publisher = 'City', ?array $fields = null, array $keywords = []): Dataset
    {
        return Dataset::nonPersonal($id, $title, $description, Licence::CcBy, $publisher, $fields ?? [new Field('item', FieldType::String, 'Item')], $keywords);
    }

    private function aggregate(string $anonymizationId = 'anon-7', int $threshold = Dataset::DEFAULT_THRESHOLD): Dataset
    {
        return Dataset::aggregate('members', 'Members', 'How many.', Licence::Cc0, 'The club', [new Field('region', FieldType::String, 'Region')], new Field('members', FieldType::Integer, 'Members'), $anonymizationId, $threshold);
    }
}
