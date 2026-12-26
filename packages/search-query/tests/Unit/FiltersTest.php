<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Problem;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class FiltersTest extends TestCase
{
    /**
     * @param list<string> $clauses
     */
    #[DataProvider('typedFilters')]
    public function testFilters(string $typed, array $clauses): void
    {
        $box = new SearchBox();

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame([], $box->problems($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typedFilters(): iterable
    {
        yield 'a text, its case kept' => ['tag:Dés', ['tag:Dés']];
        yield 'a name, whatever its case' => ['TAG:a', ['tag:a']];
        yield 'another name' => ['Étiquette:a', ['tag:a']];
        yield 'an excluded filter' => ['-tag:a,b', ['-tag:a,b']];
        yield 'a colon in a value' => ['tag:a:b', ['tag:"a:b"']];
        yield 'a value between marks' => ['tag:"jeux de société"', ['tag:"jeux de société"']];
        yield 'values between marks' => ['tag:«a, b»,c,“d”', ['tag:"a, b",c,d']];
        yield 'nothing between two commas' => ['tag:,a,,b,', ['tag:a,b']];
        yield 'a space after a comma' => ['tag:a, b', ['tag:a', 'b']];
        yield 'a text after a value between marks' => ['tag:"a"b', ['tag:a', 'b']];
        yield 'a choice, whatever its case' => ['type:PAGE', ['type:page']];
        yield 'another spelling of a choice' => ['type:Nouvelle,page', ['type:news,page']];
        yield 'yes' => ['solo:YES solo:true solo:on solo:1 solo:oui solo:vrai', ['solo:yes', 'solo:yes', 'solo:yes', 'solo:yes', 'solo:yes', 'solo:yes']];
        yield 'no' => ['solo:No solo:false solo:off solo:0 solo:non solo:faux', ['solo:no', 'solo:no', 'solo:no', 'solo:no', 'solo:no', 'solo:no']];
        yield 'a number' => ['price:5 price:=5 price:-5 price:007', ['price:5', 'price:5', 'price:-5', 'price:7']];
        yield 'numbers compared' => ['price:>5 price:>=5 price:<5 price:<=5', ['price:>5', 'price:>=5', 'price:<5', 'price:<=5']];
        yield 'numbers in a range' => ['price:1.5..2 price:5.. price:..5 price:3..3 price:-2..-1', ['price:1.5..2', 'price:>=5', 'price:<=5', 'price:3', 'price:-2..-1']];
        yield 'a comma separates numbers' => ['price:5,50', ['price:5,50']];
        yield 'long numbers' => ['price:999999999999999 price:-999999999999999 price:0.000001 price:123456789012345.1', ['price:999999999999999', 'price:-999999999999999', 'price:0.000001', 'price:123456789012345.1']];
        yield 'decimal numbers at the bound' => ['price:999999999999999.5 price:-999999999999999.5..999999999999999.5', ['price:999999999999999.5', 'price:-999999999999999.5..999999999999999.5']];
        yield 'a day' => ['date:2026-12-24 date:=2026-12-24 date:2024-02-29', ['date:2026-12-24', 'date:2026-12-24', 'date:2024-02-29']];
        yield 'a month' => ['date:2026-02 date:2024-02', ['date:2026-02-01..2026-02-28', 'date:2024-02-01..2024-02-29']];
        yield 'a year' => ['date:2026', ['date:2026-01-01..2026-12-31']];
        yield 'days compared' => ['date:>2026-12-31 date:>=2026-12-31 date:<2026-01-01 date:<=2026-01-01', ['date:>=2027-01-01', 'date:>=2026-12-31', 'date:<=2025-12-31', 'date:<=2026-01-01']];
        yield 'months compared' => ['date:>2026-02 date:>=2026-02 date:<2026-02 date:<=2026-02', ['date:>=2026-03-01', 'date:>=2026-02-01', 'date:<=2026-01-31', 'date:<=2026-02-28']];
        yield 'years compared' => ['date:>2026 date:>=2026 date:<2026 date:<=2026', ['date:>=2027-01-01', 'date:>=2026-01-01', 'date:<=2025-12-31', 'date:<=2026-12-31']];
        yield 'days in a range' => ['date:2026-01-01..2026-01-01 date:2026-01..2026-06 date:2026.. date:..2026', ['date:2026-01-01', 'date:2026-01-01..2026-06-30', 'date:>=2026-01-01', 'date:<=2026-12-31']];
        yield 'the first and the last year' => ['date:0001 date:9999 date:>=9999 date:<=0001', ['date:0001-01-01..0001-12-31', 'date:9999-01-01..9999-12-31', 'date:>=9999-01-01', 'date:<=0001-12-31']];
        yield 'a place' => ['in:/guides/setup/ in:a', ['in:guides/setup', 'in:a']];
        yield 'a place with a space' => ['in:"mes guides/été"', ['in:"mes guides/été"']];
        yield 'the deepest place' => ['in:a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a', ['in:a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a']];
        yield 'an option' => ['sort:Title', ['sort:title']];
    }

    /**
     * @param list<string> $clauses
     * @param list<string> $problems
     */
    #[DataProvider('unreadableFilters')]
    public function testWhatCannotBeReadIsLeftOut(string $typed, array $clauses, array $problems): void
    {
        $box = new SearchBox();

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame($problems, $box->problems($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function unreadableFilters(): iterable
    {
        yield 'no value' => ['type: page', ['page'], ['missing-value(type:)']];
        yield 'only commas' => ['tag:,, a', ['a'], ['missing-value(tag:,,)']];
        yield 'nothing between marks' => ['tag:"" a', ['a'], ['missing-value(tag:"")']];
        yield 'a choice not declared' => ['type:pge dés', ['dés'], ['not-a-choice(pge)']];
        yield 'a choice not declared among others' => ['type:page,pge,news', ['type:page,news'], ['not-a-choice(pge)']];
        yield 'neither yes nor no' => ['solo:peut-être', [], ['not-a-flag(peut-être)']];
        yield 'two flags' => ['solo:yes,no,yes dés', ['solo:yes', 'dés'], ['too-many-values(no,yes)']];
        yield 'no number' => ['price:5. price:.5 price:1e3 price:a price:+5', [], ['not-a-number(5.)', 'not-a-number(.5)', 'not-a-number(1e3)', 'not-a-number(a)', 'not-a-number(+5)']];
        yield 'too many digits' => ['price:1234567890123456 price:0.1234567', [], ['not-a-number(1234567890123456)', 'not-a-number(0.1234567)']];
        yield 'a number rounded past the bound' => ['price:999999999999999.999999 price:-999999999999999.999999', [], ['not-a-number(999999999999999.999999)', 'not-a-number(-999999999999999.999999)']];
        yield 'no range of numbers' => ['price:.. price:5..6..7 price:5...10 price:a..5 price:5..a price:>5..6 price:a.. price:..a', [], ['not-a-number(..)', 'not-a-number(5..6..7)', 'not-a-number(5...10)', 'not-a-number(a..5)', 'not-a-number(5..a)', 'not-a-number(>5..6)', 'not-a-number(a..)', 'not-a-number(..a)']];
        yield 'numbers in the wrong order' => ['price:10..5', [], ['reversed-range(10..5)']];
        yield 'comparisons that do not exist' => ['price:=>5 price:<>5 price:> date:=>2026 date:==2026', [], ['not-a-number(=>5)', 'not-a-number(<>5)', 'not-a-number(>)', 'not-a-date(=>2026)', 'not-a-date(==2026)']];
        yield 'days that do not exist' => ['date:2026-02-29 date:2026-13 date:0000 date:26 date:2026-1-1 date:hier', [], ['not-a-date(2026-02-29)', 'not-a-date(2026-13)', 'not-a-date(0000)', 'not-a-date(26)', 'not-a-date(2026-1-1)', 'not-a-date(hier)']];
        yield 'days before and after those that can be written' => ['date:<0001 date:>9999', [], ['not-a-date(<0001)', 'not-a-date(>9999)']];
        yield 'no range of days' => ['date:.. date:2026..2027..2028 date:a..2026 date:2026..a date:a.. date:..a', [], ['not-a-date(..)', 'not-a-date(2026..2027..2028)', 'not-a-date(a..2026)', 'not-a-date(2026..a)', 'not-a-date(a..)', 'not-a-date(..a)']];
        yield 'days in the wrong order' => ['date:2026-06..2026-01', [], ['reversed-range(2026-06..2026-01)']];
        yield 'no place' => ['in:/ in:a//b in:../a in:a/. in:a\b in:"/ a"', [], ['not-a-path(/)', 'not-a-path(a//b)', 'not-a-path(../a)', 'not-a-path(a/.)', 'not-a-path(a\b)', 'not-a-path("/ a")']];
        yield 'too deep a place' => ['in:a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a', [], ['not-a-path(a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a/a)']];
        yield 'an option given twice' => ['sort:title dés sort:date', ['sort:title', 'dés'], ['repeated-option(sort:date)']];
        yield 'an option read the second time' => ['sort:x sort:date', ['sort:date'], ['not-a-choice(x)']];
        yield 'an excluded option' => ['-sort:date sort:title', ['sort:title'], ['excluded-option(-sort:date)']];
        yield 'an option with two values' => ['sort:date,title', ['sort:date'], ['too-many-values(title)']];
        yield 'a misspelled name' => ['tyqe:page', ['"tyqe:page"'], ['misspelled-field(tyqe)']];
        yield 'an excluded misspelled name' => ['-tyqe:page', ['-"tyqe:page"'], ['misspelled-field(tyqe)']];
        yield 'a misspelled name without a value' => ['tyqe: tyqe://a tyqe:', ['"tyqe:"', '"tyqe://a"', '"tyqe:"'], []];
    }

    public function testAsManyValuesAsTheLimit(): void
    {
        $box = new SearchBox(limits: new ParserLimits(values: 2));

        self::assertSame(['tag:a,b'], $box->clauses('tag:a,b'));
        self::assertSame([], $box->problems('tag:a,b,'));
        self::assertSame(['tag:a,b'], $box->clauses('tag:a,b,c,d'));
        self::assertSame(['too-many-values(c,d)'], $box->problems('tag:a,b,c,d'));
    }

    public function testTwentyValuesByDefault(): void
    {
        $box = new SearchBox();

        self::assertSame([], $box->problems('tag:'.implode(',', range(1, 20))));
        self::assertSame(['too-many-values(21)'], $box->problems('tag:'.implode(',', range(1, 21))));
    }

    public function testTheLongestValue(): void
    {
        $box = new SearchBox();
        $longest = str_repeat('é', 100);

        self::assertSame(['tag:'.$longest], $box->clauses('tag:'.$longest));
        self::assertSame(['tag:a'], $box->clauses('tag:a,'.$longest.'é'));
        self::assertSame(['value-too-long('.$longest.'é)'], $box->problems('tag:a,'.$longest.'é'));
    }

    public function testWhatAMessageNames(): void
    {
        $parameters = static fn (string $typed): array => array_map(static fn (Problem $problem): array => $problem->parameters, new SearchBox()->read($typed)->problems);

        self::assertSame([['text' => 'x', 'field' => 'Type', 'limit' => '100', 'choices' => 'page, news']], $parameters('Type:x'));
        self::assertSame([['text' => 'no', 'field' => 'solo', 'limit' => '1']], $parameters('solo:yes,no'));
        self::assertSame([['text' => 'Étiquette:', 'field' => 'Étiquette']], $parameters('Étiquette:'));
        self::assertSame([['text' => '-sort:date', 'field' => 'sort']], $parameters('-sort:date'));
        self::assertSame([['text' => 'tyqe', 'suggestion' => 'type']], $parameters('tyqe:page'));
    }

    public function testTodayIsTheDayOfThePerson(): void
    {
        $box = new SearchBox();
        $evening = new DateTimeImmutable('2026-12-31 23:00', new DateTimeZone('America/Montreal'));

        self::assertSame(['date:2026-12-31', 'date:2026-12-31', 'date:2026-12-31'], $box->clauses("date:today date:aujourd'hui date:Aujourd’hui", $evening));
        self::assertSame(['date:2026-12-30', 'date:2026-12-30'], $box->clauses('date:yesterday date:hier', $evening));
        self::assertSame(['date:2027-01-01', 'date:2027-01-01'], $box->clauses('date:tomorrow date:demain', $evening));
        self::assertSame(['date:>=2026-12-31', 'date:2026-12-30..2027-01-01'], $box->clauses('date:>=today date:hier..demain', $evening));
        self::assertSame(['not-a-date(today)'], $box->problems('date:today'));
    }

    public function testADayPastTheLastYearIsNoDate(): void
    {
        $box = new SearchBox();

        self::assertSame(['not-a-date(demain)'], $box->problems('date:demain', new DateTimeImmutable('9999-12-31')));
        self::assertSame(['not-a-date(today)'], $box->problems('date:today', new DateTimeImmutable('9999-12-31')->modify('+1 day')));
    }

    public function testAFilterKeepsItsField(): void
    {
        $filter = new SearchBox()->read('-étiquette:a')->clauses[0];

        self::assertInstanceOf(Filter::class, $filter);
        self::assertSame('tag', $filter->field->name);
        self::assertTrue($filter->excluded);
    }
}
