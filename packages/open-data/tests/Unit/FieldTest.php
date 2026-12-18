<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use DateTimeImmutable;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Field::class)]
#[CoversClass(InvalidOpenData::class)]
final class FieldTest extends TestCase
{
    public function testItKeepsItsDescription(): void
    {
        $field = new Field('region', FieldType::String, 'Region', 'The administrative region.');

        self::assertSame('region', $field->name);
        self::assertSame(FieldType::String, $field->type);
        self::assertSame('Region', $field->title);
        self::assertSame('The administrative region.', $field->description);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Region'];
        yield 'leading digit' => ['1region'];
        yield 'leading underscore' => ['_region'];
        yield 'hyphen' => ['admin-region'];
        yield 'trailing newline' => ["region\n"];
        yield 'too long' => ['r'.str_repeat('a', 63)];
    }

    #[DataProvider('refusedNames')]
    public function testItRefusesAName(string $name): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs('The open data is invalid: a field name holds 1 to 63 lowercase letters, digits and underscores, starting with a letter.');

        new Field($name, FieldType::String, 'Title');
    }

    public function testItAcceptsTheLongestName(): void
    {
        self::assertSame(63, \strlen(new Field('r'.str_repeat('a', 62), FieldType::String, 'Title')->name));
        self::assertSame('r_2', new Field('r_2', FieldType::String, 'Title')->name);
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function refusedTexts(): iterable
    {
        yield 'empty title' => ['', null, 'title'];
        yield 'padded title' => [' Region', null, 'title'];
        yield 'title with a line break' => ["Re\ngion", null, 'title'];
        yield 'long title' => [str_repeat('a', 501), null, 'title'];
        yield 'empty description' => ['Region', '', 'description'];
        yield 'padded description' => ['Region', 'Text ', 'description'];
    }

    #[DataProvider('refusedTexts')]
    public function testItRefusesAText(string $title, ?string $description, string $what): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs(\sprintf('The open data is invalid: the %s of a field holds 1 to 500 printable characters, without spaces around them.', $what));

        new Field('region', FieldType::String, $title, $description);
    }

    public function testItAcceptsTheLongestTitle(): void
    {
        self::assertSame(500, mb_strlen(new Field('region', FieldType::String, str_repeat('é', 500))->title));
    }

    /**
     * @return iterable<string, array{FieldType, mixed, string}>
     */
    public static function acceptedCells(): iterable
    {
        yield 'missing' => [FieldType::Integer, null, ''];
        yield 'text' => [FieldType::String, 'Bas-Saint-Laurent', 'Bas-Saint-Laurent'];
        yield 'empty text' => [FieldType::String, '', ''];
        yield 'longest text' => [FieldType::String, str_repeat('é', Field::MAX_CELL), str_repeat('é', Field::MAX_CELL)];
        yield 'integer' => [FieldType::Integer, 42, '42'];
        yield 'negative integer' => [FieldType::Integer, -7, '-7'];
        yield 'integer text' => [FieldType::Integer, '1200', '1200'];
        yield 'zero text' => [FieldType::Integer, '0', '0'];
        yield 'eighteen digits' => [FieldType::Integer, '999999999999999999', '999999999999999999'];
        yield 'number' => [FieldType::Number, 3.5, '3.5'];
        yield 'number from an integer' => [FieldType::Number, 3, '3'];
        yield 'number text' => [FieldType::Number, '-0.25', '-0.25'];
        yield 'number with exponent' => [FieldType::Number, '1.5e-3', '1.5e-3'];
        yield 'large float' => [FieldType::Number, 1.0e25, '1.0E+25'];
        yield 'true' => [FieldType::Boolean, true, 'true'];
        yield 'false' => [FieldType::Boolean, false, 'false'];
        yield 'date' => [FieldType::Date, '2026-12-16', '2026-12-16'];
        yield 'date object' => [FieldType::Date, new DateTimeImmutable('2026-12-16T23:00:00-05:00'), '2026-12-16'];
    }

    #[DataProvider('acceptedCells')]
    public function testItWritesACell(FieldType $type, mixed $value, string $expected): void
    {
        self::assertSame($expected, new Field('value', $type, 'Value')->cell($value));
    }

    /**
     * @return iterable<string, array{FieldType, mixed, string}>
     */
    public static function refusedCells(): iterable
    {
        yield 'text from an integer' => [FieldType::String, 4, 'a UTF-8 text of at most 10000 characters'];
        yield 'invalid UTF-8' => [FieldType::String, "\xFF", 'a UTF-8 text of at most 10000 characters'];
        yield 'long text' => [FieldType::String, str_repeat('a', Field::MAX_CELL + 1), 'a UTF-8 text of at most 10000 characters'];
        yield 'integer from a float' => [FieldType::Integer, 1.0, 'an integer'];
        yield 'integer with a plus' => [FieldType::Integer, '+1', 'an integer'];
        yield 'integer with leading zero' => [FieldType::Integer, '012', 'an integer'];
        yield 'integer with spaces' => [FieldType::Integer, ' 1', 'an integer'];
        yield 'integer with a newline' => [FieldType::Integer, "1\n", 'an integer'];
        yield 'integer text too long' => [FieldType::Integer, '1000000000000000000', 'an integer'];
        yield 'infinite number' => [FieldType::Number, \INF, 'a finite number'];
        yield 'not a number' => [FieldType::Number, \NAN, 'a finite number'];
        yield 'number from a boolean' => [FieldType::Number, true, 'a finite number'];
        yield 'number with a comma' => [FieldType::Number, '1,5', 'a finite number'];
        yield 'number starting with a dot' => [FieldType::Number, '.5', 'a finite number'];
        yield 'number with a leading zero' => [FieldType::Number, '01.5', 'a finite number'];
        yield 'formula as a number' => [FieldType::Number, '=1+1', 'a finite number'];
        yield 'number with a trailing newline' => [FieldType::Number, "1\n", 'a finite number'];
        yield 'boolean from a text' => [FieldType::Boolean, 'true', 'a boolean'];
        yield 'impossible date' => [FieldType::Date, '2026-02-30', 'a date in the form YYYY-MM-DD'];
        yield 'date with a time' => [FieldType::Date, '2026-02-03 10:00', 'a date in the form YYYY-MM-DD'];
        yield 'date after a NUL byte' => [FieldType::Date, "\x002026-02-03", 'a date in the form YYYY-MM-DD'];
        yield 'date with a NUL byte' => [FieldType::Date, "2026-02-03\x00", 'a date in the form YYYY-MM-DD'];
        yield 'date with a trailing newline' => [FieldType::Date, "2026-02-03\n", 'a date in the form YYYY-MM-DD'];
        yield 'date with a short year' => [FieldType::Date, '226-02-03', 'a date in the form YYYY-MM-DD'];
        yield 'date with a short month' => [FieldType::Date, '2026-2-03', 'a date in the form YYYY-MM-DD'];
        yield 'date with a leading text' => [FieldType::Date, 'x2026-02-03', 'a date in the form YYYY-MM-DD'];
        yield 'date from an object' => [FieldType::Date, new stdClass(), 'a date in the form YYYY-MM-DD'];
    }

    public function testItTellsADay(): void
    {
        self::assertTrue(Field::isDay('2024-02-29'));
        self::assertFalse(Field::isDay('2025-02-29'));
        self::assertFalse(Field::isDay("2024-02-29\x00"));
    }

    #[DataProvider('refusedCells')]
    public function testItRefusesACell(FieldType $type, mixed $value, string $expected): void
    {
        $this->expectException(InvalidOpenData::class);
        $this->expectExceptionMessageIs(\sprintf('The open data is invalid: the field "value" holds %s.', $expected));

        new Field('value', $type, 'Value')->cell($value);
    }
}
