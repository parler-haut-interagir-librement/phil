<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use DateTimeImmutable;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Internal\Normalizer;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Validation;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Violation;
use Phil\CustomFields\ViolationCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Validator::class)]
#[CoversClass(Normalizer::class)]
#[CoversClass(Validation::class)]
#[CoversClass(Violation::class)]
#[CoversClass(InvalidInput::class)]
final class ValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{Field, mixed, int|string|bool|list<string>}>
     */
    public static function provideAcceptedValues(): iterable
    {
        yield 'text' => [new Field('f', FieldType::Text, 'F'), 'Hélène', 'Hélène'];
        yield 'text with a tab' => [new Field('f', FieldType::Text, 'F'), "a\tb", "a\tb"];
        yield 'text at its length' => [new Field('f', FieldType::Text, 'F', min: 2, max: 3), 'éé', 'éé'];
        yield 'text at its maximum' => [new Field('f', FieldType::Text, 'F', max: 3), 'ééé', 'ééé'];
        yield 'text of 255 characters' => [new Field('f', FieldType::Text, 'F'), str_repeat('é', 255), str_repeat('é', 255)];
        yield 'long text with lines' => [new Field('f', FieldType::LongText, 'F'), "a\r\nb\tc", "a\r\nb\tc"];
        // No field holds HTML: markup is text, kept as written for the page to escape, never read as an element or as
        // its event handler.
        yield 'long text with markup and an event handler' => [new Field('f', FieldType::LongText, 'F'), "<p onclick=\"alert(1)\">a</p>\n<b onmouseover='x'>b</b>", "<p onclick=\"alert(1)\">a</p>\n<b onmouseover='x'>b</b>"];
        yield 'text with markup and an event handler' => [new Field('f', FieldType::Text, 'F'), '<a href="#" onclick="alert(1)">a</a>', '<a href="#" onclick="alert(1)">a</a>'];
        yield 'integer' => [new Field('f', FieldType::Integer, 'F'), 12, 12];
        yield 'integer as text' => [new Field('f', FieldType::Integer, 'F'), '-12', -12];
        yield 'integer of eighteen digits' => [new Field('f', FieldType::Integer, 'F'), '999999999999999999', 999_999_999_999_999_999];
        yield 'integer at its bounds' => [new Field('f', FieldType::Integer, 'F', min: 1, max: 1), 1, 1];
        yield 'zero' => [new Field('f', FieldType::Integer, 'F'), '0', 0];
        yield 'decimal' => [new Field('f', FieldType::Decimal, 'F'), '12.5', '12.50'];
        yield 'decimal from an integer' => [new Field('f', FieldType::Decimal, 'F'), 3, '3.00'];
        yield 'decimal from a float' => [new Field('f', FieldType::Decimal, 'F'), 0.1, '0.10'];
        yield 'decimal with trailing zeros' => [new Field('f', FieldType::Decimal, 'F'), '1.2500', '1.25'];
        yield 'decimal with 32 zeros after the point' => [new Field('f', FieldType::Decimal, 'F'), '1.'.str_repeat('0', 32), '1.00'];
        yield 'decimal with leading zeros' => [new Field('f', FieldType::Decimal, 'F'), '007.1', '7.10'];
        yield 'negative decimal' => [new Field('f', FieldType::Decimal, 'F'), '-0.5', '-0.50'];
        yield 'negative zero' => [new Field('f', FieldType::Decimal, 'F'), '-0.00', '0.00'];
        yield 'negative whole zero' => [new Field('f', FieldType::Decimal, 'F', scale: 0), '-0', '0'];
        yield 'whole decimal' => [new Field('f', FieldType::Decimal, 'F', scale: 0), '12.000', '12'];
        yield 'negative whole decimal' => [new Field('f', FieldType::Decimal, 'F', scale: 0), '-12', '-12'];
        yield 'decimal at its bounds' => [new Field('f', FieldType::Decimal, 'F', min: 1.5, max: 1.5), '1.50', '1.50'];
        yield 'true' => [new Field('f', FieldType::Boolean, 'F'), true, true];
        yield 'one' => [new Field('f', FieldType::Boolean, 'F'), 1, true];
        yield 'one as text' => [new Field('f', FieldType::Boolean, 'F'), '1', true];
        yield 'true as text' => [new Field('f', FieldType::Boolean, 'F'), 'true', true];
        yield 'false' => [new Field('f', FieldType::Boolean, 'F'), false, false];
        yield 'zero as boolean' => [new Field('f', FieldType::Boolean, 'F'), 0, false];
        yield 'zero as text' => [new Field('f', FieldType::Boolean, 'F'), '0', false];
        yield 'false as text' => [new Field('f', FieldType::Boolean, 'F'), 'false', false];
        yield 'date' => [new Field('f', FieldType::Date, 'F'), '2024-02-29', '2024-02-29'];
        yield 'date from a date' => [new Field('f', FieldType::Date, 'F'), new DateTimeImmutable('2026-11-29 23:59'), '2026-11-29'];
        yield 'date at its bounds' => [new Field('f', FieldType::Date, 'F', min: '2026-01-01', max: '2026-01-01'), '2026-01-01', '2026-01-01'];
        yield 'choice' => [new Field('f', FieldType::Choice, 'F', choices: ['S', 'M']), 'M', 'M'];
        yield 'choices' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a', 'b', 'c']), ['c', 'a'], ['c', 'a']];
        yield 'choices at their bounds' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a', 'b'], min: 2, max: 2), ['a', 'b'], ['a', 'b']];
    }

    /**
     * @param int|string|bool|list<string> $expected
     */
    #[DataProvider('provideAcceptedValues')]
    public function testItAccepts(Field $field, mixed $raw, int|string|bool|array $expected): void
    {
        $validation = new Validator()->validate(new FieldSet([$field]), ['f' => $raw]);

        self::assertTrue($validation->isValid());
        self::assertSame([], $validation->violations);
        self::assertSame($expected, $validation->record()->get('f'));
    }

    /**
     * @return iterable<string, array{Field, mixed, ViolationCode, ?string}>
     */
    public static function provideRefusedValues(): iterable
    {
        yield 'text not a string' => [new Field('f', FieldType::Text, 'F'), 12, ViolationCode::Invalid, null];
        yield 'text not UTF-8' => [new Field('f', FieldType::Text, 'F'), "\xC3", ViolationCode::Invalid, null];
        yield 'text with a new line' => [new Field('f', FieldType::Text, 'F'), "a\nb", ViolationCode::Invalid, null];
        yield 'text with a delete' => [new Field('f', FieldType::Text, 'F'), "a\x7F", ViolationCode::Invalid, null];
        yield 'text with a unit separator' => [new Field('f', FieldType::Text, 'F'), "a\x1F", ViolationCode::Invalid, null];
        yield 'text with a backspace' => [new Field('f', FieldType::Text, 'F'), "a\x08", ViolationCode::Invalid, null];
        yield 'long text with a shift out' => [new Field('f', FieldType::LongText, 'F'), "a\x0E", ViolationCode::Invalid, null];
        yield 'long text with a unit separator' => [new Field('f', FieldType::LongText, 'F'), "a\x1F", ViolationCode::Invalid, null];
        yield 'decimal with too many digits after the point' => [new Field('f', FieldType::Decimal, 'F'), '1.'.str_repeat('0', 33), ViolationCode::Invalid, null];
        yield 'text with a null byte' => [new Field('f', FieldType::Text, 'F'), "\x00", ViolationCode::Invalid, null];
        yield 'long text with a null byte' => [new Field('f', FieldType::LongText, 'F'), "a\x00", ViolationCode::Invalid, null];
        yield 'long text with an escape' => [new Field('f', FieldType::LongText, 'F'), "a\x1B", ViolationCode::Invalid, null];
        yield 'long text with a form feed' => [new Field('f', FieldType::LongText, 'F'), "a\x0C", ViolationCode::Invalid, null];
        yield 'long text with a vertical tab' => [new Field('f', FieldType::LongText, 'F'), "a\x0B", ViolationCode::Invalid, null];
        yield 'long text with a backspace' => [new Field('f', FieldType::LongText, 'F'), "a\x08", ViolationCode::Invalid, null];
        yield 'long text with a delete' => [new Field('f', FieldType::LongText, 'F'), "a\x7F", ViolationCode::Invalid, null];
        yield 'text too short' => [new Field('f', FieldType::Text, 'F', min: 3), 'éé', ViolationCode::TooShort, '3'];
        yield 'text too long' => [new Field('f', FieldType::Text, 'F', max: 2), 'ééé', ViolationCode::TooLong, '2'];
        yield 'text of 256 characters' => [new Field('f', FieldType::Text, 'F'), str_repeat('a', 256), ViolationCode::TooLong, '255'];
        yield 'integer as float' => [new Field('f', FieldType::Integer, 'F'), 1.0, ViolationCode::Invalid, null];
        yield 'integer with a sign' => [new Field('f', FieldType::Integer, 'F'), '+1', ViolationCode::Invalid, null];
        yield 'integer of nineteen digits' => [new Field('f', FieldType::Integer, 'F'), '1234567890123456789', ViolationCode::Invalid, null];
        yield 'integer with a new line' => [new Field('f', FieldType::Integer, 'F'), "1\n", ViolationCode::Invalid, null];
        yield 'integer with a decimal' => [new Field('f', FieldType::Integer, 'F'), '1.0', ViolationCode::Invalid, null];
        yield 'integer below' => [new Field('f', FieldType::Integer, 'F', min: 2), 1, ViolationCode::BelowMinimum, '2'];
        yield 'integer above' => [new Field('f', FieldType::Integer, 'F', max: 2), 3, ViolationCode::AboveMaximum, '2'];
        yield 'decimal not a number' => [new Field('f', FieldType::Decimal, 'F'), 'abc', ViolationCode::Invalid, null];
        yield 'decimal as boolean' => [new Field('f', FieldType::Decimal, 'F'), true, ViolationCode::Invalid, null];
        yield 'decimal with a comma' => [new Field('f', FieldType::Decimal, 'F'), '1,5', ViolationCode::Invalid, null];
        yield 'decimal without integer part' => [new Field('f', FieldType::Decimal, 'F'), '.5', ViolationCode::Invalid, null];
        yield 'decimal with a new line' => [new Field('f', FieldType::Decimal, 'F'), "1.5\n", ViolationCode::Invalid, null];
        yield 'decimal with an exponent' => [new Field('f', FieldType::Decimal, 'F'), 1.0E25, ViolationCode::Invalid, null];
        yield 'infinite decimal' => [new Field('f', FieldType::Decimal, 'F'), \INF, ViolationCode::Invalid, null];
        yield 'decimal of nineteen digits' => [new Field('f', FieldType::Decimal, 'F'), '1234567890123456789', ViolationCode::Invalid, null];
        yield 'decimal too precise' => [new Field('f', FieldType::Decimal, 'F'), '1.255', ViolationCode::TooPrecise, '2'];
        yield 'whole decimal too precise' => [new Field('f', FieldType::Decimal, 'F', scale: 0), '1.5', ViolationCode::TooPrecise, '0'];
        yield 'decimal below' => [new Field('f', FieldType::Decimal, 'F', min: 1.5), '1.49', ViolationCode::BelowMinimum, '1.5'];
        yield 'decimal above' => [new Field('f', FieldType::Decimal, 'F', max: 1.5), '1.51', ViolationCode::AboveMaximum, '1.5'];
        yield 'boolean as text' => [new Field('f', FieldType::Boolean, 'F'), 'yes', ViolationCode::Invalid, null];
        yield 'boolean as two' => [new Field('f', FieldType::Boolean, 'F'), 2, ViolationCode::Invalid, null];
        yield 'date as text' => [new Field('f', FieldType::Date, 'F'), 'tomorrow', ViolationCode::Invalid, null];
        yield 'date that does not exist' => [new Field('f', FieldType::Date, 'F'), '2023-02-29', ViolationCode::Invalid, null];
        yield 'date as number' => [new Field('f', FieldType::Date, 'F'), 20260101, ViolationCode::Invalid, null];
        yield 'date below' => [new Field('f', FieldType::Date, 'F', min: '2026-01-02'), '2026-01-01', ViolationCode::BelowMinimum, '2026-01-02'];
        yield 'date above' => [new Field('f', FieldType::Date, 'F', max: '2026-01-02'), '2026-01-03', ViolationCode::AboveMaximum, '2026-01-02'];
        yield 'choice not a string' => [new Field('f', FieldType::Choice, 'F', choices: ['1']), 1, ViolationCode::Invalid, null];
        yield 'not a choice' => [new Field('f', FieldType::Choice, 'F', choices: ['S']), 's', ViolationCode::NotAChoice, null];
        yield 'choices not a list' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a']), ['x' => 'a'], ViolationCode::Invalid, null];
        yield 'choices as a string' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a']), 'a', ViolationCode::Invalid, null];
        yield 'choices with a number' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['1']), [1], ViolationCode::Invalid, null];
        yield 'choices with an unknown one' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a']), ['a', 'b'], ViolationCode::NotAChoice, null];
        yield 'choices with a duplicate' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a', 'b']), ['a', 'a'], ViolationCode::Duplicate, null];
        yield 'too few choices' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a', 'b'], min: 2), ['a'], ViolationCode::TooShort, '2'];
        yield 'too many choices' => [new Field('f', FieldType::MultiChoice, 'F', choices: ['a', 'b'], max: 1), ['a', 'b'], ViolationCode::TooLong, '1'];
        yield 'value of a formula' => [new Field('f', FieldType::Formula, 'F', formula: '1'), 2, ViolationCode::Computed, null];
    }

    #[DataProvider('provideRefusedValues')]
    public function testItRefuses(Field $field, mixed $raw, ViolationCode $code, ?string $limit): void
    {
        $validation = new Validator()->validate(new FieldSet([$field]), ['f' => $raw]);

        self::assertFalse($validation->isValid());
        self::assertEquals([new Violation('f', $code, $limit)], $validation->violations);
    }

    public function testMissingValuesTakeTheirDefaultOrAreRequired(): void
    {
        $set = new FieldSet([
            new Field('name', FieldType::Text, 'Name', true),
            new Field('seats', FieldType::Integer, 'Seats', true, 10),
            new Field('note', FieldType::Text, 'Note'),
            new Field('tags', FieldType::MultiChoice, 'Tags', true, choices: ['a']),
            new Field('level', FieldType::Choice, 'Level', default: 'a', choices: ['a']),
        ]);
        $validation = new Validator()->validate($set, ['name' => '', 'tags' => [], 'note' => null]);

        self::assertEquals([new Violation('name', ViolationCode::Required), new Violation('tags', ViolationCode::Required)], $validation->violations);
        self::assertEquals([new Violation('tags', ViolationCode::Required)], $validation->violationsOf('tags'));
        self::assertSame([], $validation->violationsOf('seats'));

        $record = new Validator()->validate($set, ['name' => 'Ada', 'tags' => ['a']])->record();

        self::assertSame(10, $record->get('seats'));
        self::assertNull($record->get('note'));
        self::assertSame('a', $record->get('level'));
        self::assertSame(3, new Validator()->validate($set, ['name' => 'Ada', 'tags' => ['a'], 'seats' => 3])->record()->get('seats'));
    }

    public function testUnknownKeysAreRefused(): void
    {
        $validation = new Validator()->validate(new FieldSet([new Field('a', FieldType::Text, 'A')]), ['a' => 'x', 'b' => 'y', 3 => 'z']);

        self::assertEquals([new Violation('b', ViolationCode::Unknown), new Violation('3', ViolationCode::Unknown)], $validation->violations);
    }

    public function testEveryViolationIsReportedAndTheRecordRefused(): void
    {
        $set = new FieldSet([new Field('a', FieldType::Integer, 'A'), new Field('b', FieldType::Integer, 'B'), new Field('c', FieldType::Formula, 'C', formula: 'a + b')]);
        $validation = new Validator()->validate($set, ['a' => 'x', 'b' => 'y']);

        self::assertCount(2, $validation->violations);
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('The input was refused: a invalid, b invalid.');
        $validation->record();
    }

    public function testFormulasAreComputedInOrderAndRounded(): void
    {
        $set = new FieldSet([
            new Field('total', FieldType::Formula, 'Total', formula: 'subtotal + tax'),
            new Field('tax', FieldType::Formula, 'Tax', formula: 'subtotal * 0.14975'),
            new Field('subtotal', FieldType::Formula, 'Subtotal', formula: 'price * quantity'),
            new Field('price', FieldType::Decimal, 'Price'),
            new Field('quantity', FieldType::Integer, 'Quantity'),
            new Field('whole', FieldType::Formula, 'Whole', scale: 0, formula: 'price * 2'),
            new Field('count', FieldType::Formula, 'Count', scale: 0, formula: 'quantity * 2'),
            new Field('paid', FieldType::Boolean, 'Paid'),
            new Field('due', FieldType::Formula, 'Due', formula: 'not paid'),
            new Field('nothing', FieldType::Formula, 'Nothing', formula: 'price / 0'),
            new Field('huge', FieldType::Formula, 'Huge', scale: 0, formula: '10000000000 * 10000000000'),
            new Field('large', FieldType::Formula, 'Large', scale: 0, formula: '8900000000000000000 + 0.0'),
            new Field('negative', FieldType::Formula, 'Negative', scale: 0, formula: '-8900000000000000000 - 0.0'),
            new Field('edge', FieldType::Formula, 'Edge', scale: 0, formula: '9000000000000000000 + 0.0'),
            new Field('exact', FieldType::Formula, 'Exact', scale: 3, formula: 'quantity'),
            new Field('big', FieldType::Formula, 'Big', scale: 0, formula: '9000000000 * 1000000000'),
        ]);

        self::assertSame(['subtotal', 'tax', 'total', 'whole', 'count', 'due', 'nothing', 'huge', 'large', 'negative', 'edge', 'exact', 'big'], $set->formulaOrder);

        $record = new Validator()->validate($set, ['price' => '10.25', 'quantity' => 3, 'paid' => false])->record();

        self::assertSame(30.75, $record->get('subtotal'));
        self::assertSame(4.6, $record->get('tax'));
        self::assertSame(35.35, $record->get('total'));
        self::assertSame(21, $record->get('whole'));
        self::assertSame(6, $record->get('count'));
        self::assertTrue($record->get('due'));
        self::assertNull($record->get('nothing'));
        self::assertNull($record->get('huge'));
        self::assertSame(8_900_000_000_000_000_000, $record->get('large'));
        self::assertSame(-8_900_000_000_000_000_000, $record->get('negative'));
        self::assertNull($record->get('edge'));
        self::assertSame(3.0, $record->get('exact'));
        self::assertSame(9_000_000_000_000_000_000, $record->get('big'));
    }

    public function testFormulasAggregateRelatedRecords(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $course = new FieldSet([new Field('length', FieldType::Formula, 'Length', scale: 1, formula: 'sum(lessons.minutes) / 60')], [new Relation('lessons', $lessons)]);
        $validator = new Validator(maxRelated: 2);
        $related = ['lessons' => [
            $validator->validate($lessons, ['minutes' => 45])->record(),
            $validator->validate($lessons, ['minutes' => 50])->record(),
        ]];

        self::assertSame(1.6, $validator->validate($course, [], $related)->record()->get('length'));
        self::assertSame(0.0, $validator->validate($course, [])->record()->get('length'));
    }

    public function testRelatedRecordsAreBounded(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $course = new FieldSet([], [new Relation('lessons', $lessons)]);
        $record = new Validator()->validate($lessons, ['minutes' => 1])->record();

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('A validation reads at most 1 records of a relation.');
        new Validator(1)->validate($course, [], ['lessons' => [$record, $record]]);
    }

    public function testAnUnknownRelationIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('The field set has no relation "lessons".');
        new Validator()->validate(new FieldSet(), [], ['lessons' => []]);
    }

    public function testTheBoundOfRelatedRecordsIsChecked(): void
    {
        self::assertInstanceOf(Validator::class, new Validator(1));
        self::assertInstanceOf(Validator::class, new Validator(1_000_000));

        foreach ([0, 1_000_001] as $bound) {
            try {
                new Validator($bound);
                self::fail('The bound was accepted.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('A validation reads from 1 to 1,000,000 related records.', $invalidInput->getMessage());
            }
        }
    }
}
