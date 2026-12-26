<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Closure;
use Phil\SearchQuery\Exception\InvalidLimits;
use Phil\SearchQuery\Exception\InvalidSyntax;
use Phil\SearchQuery\Exception\SearchQueryException;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Syntax;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class SyntaxTest extends TestCase
{
    public function testAFieldIsFoundByEachOfItsNames(): void
    {
        $tag = Field::text('tag')->named('étiquette', 'Straße');
        $syntax = new Syntax([$tag, Field::flag('solo')]);

        self::assertSame($tag, $syntax->field('tag'));
        self::assertSame($tag, $syntax->field('ÉTIQUETTE'));
        self::assertSame($tag, $syntax->field('STRASSE'));
        self::assertNull($syntax->field('autre'));
        self::assertFalse($syntax->labels);
        self::assertNull(new Syntax()->field('tag'));
    }

    #[DataProvider('misspelledNames')]
    public function testTheNearestName(string $typed, ?string $nearest): void
    {
        self::assertSame($nearest, new Syntax([Field::text('tag')->named('étiquette', 'dés'), Field::text('type'), Field::path('in'), Field::text('types')->named('étêté')])->nearest($typed));
    }

    /**
     * @return iterable<array{string, ?string}>
     */
    public static function misspelledNames(): iterable
    {
        yield ['tga', null];
        yield ['tab', 'tag'];
        yield ['TAB', 'tag'];
        yield ['typo', 'type'];
        yield ['typess', 'types'];
        yield ['tyyyes', 'types'];
        yield ['txxes', 'types'];
        yield ['txxxs', null];
        yield ['it', null];
        yield ['i', null];
        yield ['ié', null];
        // The first of the two names as near.
        yield ['typex', 'type'];
        yield ['àtàtà', null];
        yield ['', null];
        // One letter apart, though "é" has two bytes.
        yield ['des', 'dés'];
        yield ['dès', 'dés'];
        yield ['etiqette', 'étiquette'];
        yield ['etiqete', null];
    }

    public function testTheNearestOfTheLongestNames(): void
    {
        $longest = str_repeat('ß', 63);
        $syntax = new Syntax([Field::text('a')->named($longest.'é')]);

        self::assertSame(str_repeat('s', 126).'é', $syntax->nearest($longest.'e'));

        // Each of these letters is three once case folded, the most there is.
        self::assertSame(str_repeat(mb_convert_case('ΐ', \MB_CASE_FOLD), 64), new Syntax([Field::text('a')->named(str_repeat('ΐ', 64))])->nearest(str_repeat('ΐ', 63).'ΰ'));

        $letters = implode('', array_map(mb_chr(...), range(0x4E00, 0x4E00 + 299)));

        self::assertNull($syntax->nearest($letters));
        self::assertNull(new Syntax([Field::text('a')->named(str_repeat('x', 64))])->nearest(str_repeat('x', 193)));
    }

    public function testAsManyFieldsAsTheLimit(): void
    {
        $fields = array_map(static fn (int $number): Field => Field::text('f'.$number), range(1, 51));

        self::assertCount(50, new Syntax(\array_slice($fields, 0, 50))->fields);

        $this->expectException(InvalidSyntax::class);
        $this->expectExceptionMessageIsOrContains('A syntax has 50 fields at most, 51 given.');

        new Syntax($fields);
    }

    public function testTwoFieldsOfTheSameNameAreRefused(): void
    {
        $this->expectException(InvalidSyntax::class);
        $this->expectExceptionMessageIsOrContains('Two fields are named "Tag".');

        new Syntax([Field::text('tag'), Field::text('b')->named('Tag')]);
    }

    public function testTheLimits(): void
    {
        $default = new ParserLimits();
        $largest = new ParserLimits(2_000, 100, 100, 500);
        $smallest = new ParserLimits(1, 1, 1, 1);

        self::assertSame([500, 20, 20, 100], [$default->characters, $default->clauses, $default->values, $default->valueCharacters]);
        self::assertSame([2_000, 100, 100, 500], [$largest->characters, $largest->clauses, $largest->values, $largest->valueCharacters]);
        self::assertSame([1, 1, 1, 1], [$smallest->characters, $smallest->clauses, $smallest->values, $smallest->valueCharacters]);
    }

    /**
     * @param Closure(): ParserLimits $declare
     */
    #[DataProvider('wrongLimits')]
    public function testALimitOutOfRangeIsRefused(string $message, Closure $declare): void
    {
        try {
            $declare();
            self::fail('The limit is accepted.');
        } catch (SearchQueryException $searchQueryException) {
            self::assertInstanceOf(InvalidLimits::class, $searchQueryException);
            self::assertStringContainsString($message, $searchQueryException->getMessage());
        }
    }

    /**
     * @return iterable<array{string, Closure(): ParserLimits}>
     */
    public static function wrongLimits(): iterable
    {
        foreach ([0, 2_001] as $value) {
            yield ['The characters of a text', static fn (): ParserLimits => new ParserLimits(characters: $value)];
        }

        foreach ([0, 101] as $value) {
            yield ['The clauses of a query', static fn (): ParserLimits => new ParserLimits(clauses: $value)];
            yield ['The values of a filter', static fn (): ParserLimits => new ParserLimits(values: $value)];
        }

        foreach ([0, 501] as $value) {
            yield ['The characters of a value', static fn (): ParserLimits => new ParserLimits(valueCharacters: $value)];
        }
    }
}
