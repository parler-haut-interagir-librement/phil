<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Closure;
use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Exception\SearchQueryException;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\Filter;
use Phil\SearchQuery\Text;
use Phil\SearchQuery\Value\FilterValue;
use Phil\SearchQuery\Value\FlagValue;
use Phil\SearchQuery\Value\TextValue;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class ClausesTest extends TestCase
{
    public function testAClauseBuiltHasNoPlace(): void
    {
        $filter = new Filter(Field::text('tag'), [new TextValue('a'), new TextValue('b c')]);

        self::assertNull($filter->span);
        self::assertFalse($filter->excluded);
        self::assertSame('tag:a,"b c"', $filter->write());
        self::assertNull(Text::word('a')->span);
        self::assertFalse(Text::word('a')->excluded);
        self::assertFalse(Text::phrase('a')->excluded);
        self::assertSame(str_repeat('é', 500), Text::word(str_repeat('é', 500))->text);
    }

    public function testAsManyValuesAsTheLimit(): void
    {
        self::assertCount(100, new Filter(Field::text('tag'), array_fill(0, 100, new TextValue('a')))->values);
    }

    /**
     * @param Closure(): (Clause|FilterValue) $build
     */
    #[DataProvider('wrongClauses')]
    public function testAClauseNobodyCouldTypeIsRefused(string $message, Closure $build): void
    {
        try {
            $build();
            self::fail('The clause is accepted.');
        } catch (SearchQueryException $searchQueryException) {
            self::assertInstanceOf(InvalidClause::class, $searchQueryException);
            self::assertSame($message, $searchQueryException->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, Closure(): (Clause|FilterValue)}>
     */
    public static function wrongClauses(): iterable
    {
        $text = 'A text to find is 1 to 500 characters, without control characters or spaces around it.';
        $value = 'A value is 1 to 500 characters, without control characters or spaces around it.';

        yield 'an empty word' => [$text, static fn (): Clause => Text::word('')];
        yield 'a word with a control character' => [$text, static fn (): Clause => Text::word("a\0b")];
        yield 'a word that is not UTF-8' => [$text, static fn (): Clause => Text::word("a\xFF")];
        yield 'too long a word' => [$text, static fn (): Clause => Text::word(str_repeat('é', 501))];
        yield 'two words' => ['A word holds no space: several words are a phrase, or as many clauses.', static fn (): Clause => Text::word('a b')];
        yield 'a phrase with two spaces' => [$text, static fn (): Clause => Text::phrase('a  b')];
        yield 'an empty value' => [$value, static fn (): FilterValue => new TextValue('')];
        yield 'a value with a space around it' => [$value, static fn (): FilterValue => new TextValue(' a')];
        yield 'a filter without a value' => ['A filter on "tag" has at least one value.', static fn (): Clause => new Filter(Field::text('tag'), [])];
        yield 'a filter with too many values' => ['A filter on "tag" has 100 values at most, 101 given.', static fn (): Clause => new Filter(Field::text('tag'), array_fill(0, 101, new TextValue('a')))];
        yield 'a flag with two values' => ['A filter on "solo" has 1 values at most, 2 given.', static fn (): Clause => new Filter(Field::flag('solo'), [new FlagValue(true), new FlagValue(false)])];
        yield 'an excluded option' => ['"sort" is an option: it is never excluded.', static fn (): Clause => new Filter(Field::text('sort')->single(), [new TextValue('a')], true)];
        yield 'a value of another kind' => ['"yes" is not a value of the field "tag".', static fn (): Clause => new Filter(Field::text('tag'), [new TextValue('a'), new FlagValue(true)])];
    }
}
