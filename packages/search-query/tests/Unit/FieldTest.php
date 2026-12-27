<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Closure;
use Phil\SearchQuery\Exception\InvalidSyntax;
use Phil\SearchQuery\Exception\SearchQueryException;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\FieldKind;
use Phil\SearchQuery\Value\DateRange;
use Phil\SearchQuery\Value\FilterValue;
use Phil\SearchQuery\Value\FlagValue;
use Phil\SearchQuery\Value\NumberRange;
use Phil\SearchQuery\Value\TextValue;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class FieldTest extends TestCase
{
    public function testEachKind(): void
    {
        self::assertSame(
            [FieldKind::Text, FieldKind::Choice, FieldKind::Flag, FieldKind::Number, FieldKind::Date, FieldKind::Path],
            array_map(static fn (Field $field): FieldKind => $field->kind, [Field::text('a'), Field::choice('a', ['x']), Field::flag('a'), Field::number('a'), Field::date('a'), Field::path('a')]),
        );
    }

    public function testNamesAndSpellingsAreAdded(): void
    {
        $field = Field::choice('type', ['Page', '2026', 'l’un'])->named('sorte', 'genre')->named('genre', 'été-1_a')->spelled(['feuille' => 'Page', '26' => '2026'])->single();

        self::assertSame('type', $field->name);
        self::assertSame(['sorte', 'genre', 'été-1_a'], $field->aliases);
        self::assertSame(['Page', '2026', 'l’un'], $field->choices());
        self::assertSame('Page', $field->choiceSpelled('PAGE'));
        self::assertSame('Page', $field->choiceSpelled('Feuille'));
        self::assertSame('2026', $field->choiceSpelled('2026'));
        self::assertSame('2026', $field->choiceSpelled('26'));
        self::assertSame('l’un', $field->choiceSpelled("l'un"));
        self::assertNull($field->choiceSpelled('autre'));
        self::assertTrue($field->single);
        self::assertTrue($field->named('x')->single);
        self::assertTrue($field->spelled(['x' => 'Page'])->single);
        self::assertFalse(Field::choice('type', ['Page'])->single);
        self::assertSame([], Field::text('tag')->choices());
        self::assertSame(['sorte'], Field::text('tag')->named('sorte')->single()->aliases);
    }

    public function testHowManyValuesAFilterMayHave(): void
    {
        self::assertSame(20, Field::text('tag')->maxValues(20));
        self::assertSame(1, Field::text('tag')->single()->maxValues(20));
        self::assertSame(1, Field::flag('solo')->maxValues(20));
    }

    /**
     * @param list<FilterValue> $accepted
     */
    #[DataProvider('values')]
    public function testTheValuesOfEachKind(Field $field, array $accepted): void
    {
        $values = [new TextValue('page'), new TextValue('a/b/'), new FlagValue(true), NumberRange::exactly(5), DateRange::on('2026-12-24')];

        self::assertEquals($accepted, array_values(array_filter($values, $field->accepts(...))));
    }

    /**
     * @return iterable<string, array{Field, list<FilterValue>}>
     */
    public static function values(): iterable
    {
        yield 'text' => [Field::text('a'), [new TextValue('page'), new TextValue('a/b/')]];
        yield 'choice' => [Field::choice('a', ['page']), [new TextValue('page')]];
        yield 'path' => [Field::path('a'), [new TextValue('page')]];
        yield 'flag' => [Field::flag('a'), [new FlagValue(true)]];
        yield 'number' => [Field::number('a'), [NumberRange::exactly(5)]];
        yield 'date' => [Field::date('a'), [DateRange::on('2026-12-24')]];
    }

    public function testTheLargestDeclarations(): void
    {
        $aliases = array_map(static fn (int $number): string => 'n'.$number, range(1, Field::MAX_ALIASES));
        $values = array_map(strval(...), range(1, Field::MAX_CHOICES));

        self::assertCount(20, Field::text(str_repeat('a', 64))->named(...$aliases)->aliases);
        self::assertCount(500, Field::choice('a', $values)->choices());
        self::assertSame([str_repeat('é', 64)], Field::text('a')->named(str_repeat('é', 64))->aliases);
    }

    /**
     * @param Closure(): Field $declare
     */
    #[DataProvider('wrongDeclarations')]
    public function testAWrongDeclarationIsRefused(string $message, Closure $declare): void
    {
        try {
            $declare();
            self::fail('The declaration is accepted.');
        } catch (SearchQueryException $searchQueryException) {
            self::assertInstanceOf(InvalidSyntax::class, $searchQueryException);
            self::assertSame($message, $searchQueryException->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, Closure(): Field}>
     */
    public static function wrongDeclarations(): iterable
    {
        foreach (['', 'Type', '1a', 'à', 'a-b', "a\n", str_repeat('a', 65)] as $name) {
            yield 'the name '.json_encode($name) => ['A field is 1 to 64 lower-case letters, digits or "_", starting with a letter; "'.$name.'" is not.', static fn (): Field => Field::text($name)];
        }

        foreach (['', '1a', '-a', 'a b', 'a:b', "a\n", "\xFF", str_repeat('é', 65)] as $alias) {
            yield 'the other name '.json_encode($alias, \JSON_INVALID_UTF8_SUBSTITUTE) => ['Another name of the field "a" is 1 to 64 letters, digits, "_" or "-", starting with a letter.', static fn (): Field => Field::text('a')->named('ok', $alias)];
        }

        yield 'too many names' => ['A field has 20 other names at most; "a" has 21.', static fn (): Field => Field::text('a')->named(...array_map(static fn (int $number): string => 'n'.$number, range(1, 21)))];
        yield 'no choice' => ['The field "a" has no value to choose.', static fn (): Field => Field::choice('a', [])];
        yield 'too many choices' => ['A field has 500 choices at most, their spellings counted; "a" has 501.', static fn (): Field => Field::choice('a', array_map(strval(...), range(1, 501)))];
        yield 'an empty choice' => ['A choice of the field "a" is a text of 1 to 500 characters, without spaces around it.', static fn (): Field => Field::choice('a', [''])];
        yield 'a choice with a space around it' => ['A choice of the field "a" is a text of 1 to 500 characters, without spaces around it.', static fn (): Field => Field::choice('a', ['x '])];
        yield 'a choice that is not UTF-8' => ['A choice of the field "a" is a text of 1 to 500 characters, without spaces around it.', static fn (): Field => Field::choice('a', ["\xFF"])];
        yield 'two choices told apart by their case' => ['"page" stands for two choices of the field "a".', static fn (): Field => Field::choice('a', ['Page', 'page'])];
        yield 'a spelling of two choices' => ['"Y" stands for two choices of the field "a".', static fn (): Field => Field::choice('a', ['x', 'y'])->spelled(['Y' => 'x'])];
        yield 'a spelling of no choice' => ['"y" is not a choice of the field "a".', static fn (): Field => Field::choice('a', ['x'])->spelled(['z' => 'y'])];
    }
}
