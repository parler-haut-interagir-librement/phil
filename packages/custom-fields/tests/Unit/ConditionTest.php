<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Condition;
use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Record;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Validation;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Violation;
use Phil\CustomFields\ViolationCode;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Condition::class)]
#[CoversClass(FieldSet::class)]
#[CoversClass(Validator::class)]
#[CoversClass(Validation::class)]
#[CoversClass(Record::class)]
final class ConditionTest extends TestCase
{
    public function testAHiddenFieldIsNeitherRequiredNorRead(): void
    {
        $validator = new Validator();
        $set = $this->diet();

        $validation = $validator->validate($set, ['diet' => 'none', 'allergy' => str_repeat('x', 300)]);
        self::assertTrue($validation->isValid());
        self::assertSame(['allergy', 'severity'], $validation->hidden);
        self::assertSame(['diet' => 'none'], $validation->record()->stored());
        self::assertNull($validation->record()->get('allergy'));
        self::assertFalse($validation->record()->isShown('allergy'));
        self::assertTrue($validation->record()->isShown('diet'));

        $validation = $validator->validate($set, ['diet' => 'allergy']);
        self::assertEquals([new Violation('allergy', ViolationCode::Required)], $validation->violations);
        self::assertSame(['severity'], $validation->hidden);

        $record = $validator->validate($set, ['diet' => 'allergy', 'allergy' => 'nuts'])->record();
        self::assertTrue($record->isShown('allergy'));
        self::assertSame(['diet' => 'allergy', 'allergy' => 'nuts', 'severity' => 1], $record->stored());
    }

    public function testAHiddenFieldKeepsTheValueItHad(): void
    {
        $stored = ['diet' => 'allergy', 'allergy' => 'nuts', 'severity' => 3];
        $record = new Validator()->validate($this->diet(), ['diet' => 'none', 'allergy' => 'forged', 'severity' => 9], stored: $stored)->record();

        self::assertNull($record->get('allergy'));
        self::assertNull($record->get('severity'));
        self::assertSame(['diet' => 'none', 'allergy' => 'nuts', 'severity' => 3], $record->stored());

        $shown = new Validator()->validate($this->diet(), ['diet' => 'allergy', 'allergy' => 'milk'], stored: $stored)->record();
        self::assertSame(['diet' => 'allergy', 'allergy' => 'milk', 'severity' => 3], $shown->stored());
    }

    /**
     * @return iterable<string, array{mixed, array<string, mixed>}>
     */
    public static function storedValues(): iterable
    {
        yield 'a value the definition refuses now' => [12, ['note' => 12]];
        yield 'false' => [false, ['note' => false]];
        yield 'zero' => [0, ['note' => 0]];
        yield 'a decimal number' => [1.5, ['note' => 1.5]];
        yield 'a list' => [['a', 'b'], ['note' => ['a', 'b']]];
        yield 'a list with something else' => [['x' => 'a', 'y' => 1], ['note' => ['a']]];
        yield 'an empty list' => [[], []];
        yield 'an empty text' => ['', []];
        yield 'nothing' => [null, []];
        yield 'an object' => [(object) [], []];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('storedValues')]
    public function testAStoredValueIsKeptAsItIs(mixed $stored, array $expected): void
    {
        $set = new FieldSet([new Field('more', FieldType::Boolean, 'More'), new Field('note', FieldType::Text, 'Note', shownWhen: new Condition('more', true))]);

        self::assertSame($expected, new Validator()->validate($set, [], stored: ['note' => $stored])->record()->stored());
    }

    public function testAHiddenSecretKeepsItsValueApart(): void
    {
        $set = new FieldSet([
            new Field('provider', FieldType::Choice, 'Provider', choices: ['none', 'stripe'], visibility: Visibility::Internal),
            new Field('api_key', FieldType::Text, 'API key', required: true, visibility: Visibility::Secret, shownWhen: new Condition('provider', 'stripe')),
        ]);
        $record = new Validator()->validate($set, ['provider' => 'none', 'api_key' => 'forged'], stored: ['provider' => 'stripe', 'api_key' => 'sk'])->record();

        self::assertNull($record->secret('api_key'));
        self::assertSame(['api_key' => 'sk'], $record->secrets());
        self::assertSame(['provider' => 'none'], $record->stored());
    }

    /**
     * @return iterable<string, array{Field, list<int|float|string|bool>, mixed, bool}>
     */
    public static function sources(): iterable
    {
        $choice = new Field('source', FieldType::Choice, 'S', choices: ['a', 'b', 'c']);
        yield 'one of the values' => [$choice, ['a', 'b'], 'b', true];
        yield 'none of the values' => [$choice, ['a', 'b'], 'c', false];
        yield 'no value' => [$choice, ['a'], null, false];
        yield 'default' => [new Field('source', FieldType::Choice, 'S', default: 'a', choices: ['a', 'b']), ['a'], null, true];
        $choices = new Field('source', FieldType::MultiChoice, 'S', choices: ['a', 'b', 'c'], min: 2);
        yield 'a value among several' => [$choices, ['a'], ['b', 'a'], true];
        yield 'no value among several' => [$choices, ['a'], ['b', 'c'], false];
        yield 'checked' => [new Field('source', FieldType::Boolean, 'S'), [true], '1', true];
        yield 'unchecked' => [new Field('source', FieldType::Boolean, 'S'), [false], '0', true];
        yield 'unchecked, waiting for checked' => [new Field('source', FieldType::Boolean, 'S'), [true], false, false];
        yield 'integer entered as text' => [new Field('source', FieldType::Integer, 'S'), [3], '3', true];
        yield 'decimal written another way' => [new Field('source', FieldType::Decimal, 'S'), [1.5], '1.50', true];
        yield 'date' => [new Field('source', FieldType::Date, 'S'), ['2026-12-26'], '2026-12-26', true];
        yield 'text' => [new Field('source', FieldType::Text, 'S'), ['Yes'], 'yes', false];
    }

    /**
     * @param list<int|float|string|bool> $values
     */
    #[DataProvider('sources')]
    public function testTheValueOfTheOtherFieldShowsTheField(Field $source, array $values, mixed $entered, bool $shown): void
    {
        $set = new FieldSet([new Field('target', FieldType::Text, 'T', shownWhen: new Condition('source', ...$values)), $source]);

        self::assertSame($shown, new Validator()->validate($set, ['source' => $entered])->record()->isShown('target'));
    }

    public function testAFieldBehindAHiddenOrRefusedOneIsHidden(): void
    {
        $set = new FieldSet([
            new Field('c', FieldType::Text, 'C', required: true, shownWhen: new Condition('b', true)),
            new Field('b', FieldType::Boolean, 'B', shownWhen: new Condition('a', 2)),
            new Field('a', FieldType::Integer, 'A', max: 5),
        ]);
        $validator = new Validator();

        self::assertSame(['a', 'b', 'c'], $set->conditionOrder);
        self::assertSame(['b', 'c'], $validator->validate($set, ['a' => 1, 'b' => true])->hidden);
        self::assertSame(['b', 'c'], $validator->validate($set, ['a' => 9, 'b' => true])->hidden);
        self::assertSame([], $validator->validate($set, ['a' => 2, 'b' => true])->hidden);
    }

    public function testViolationsStayInDisplayOrder(): void
    {
        $set = new FieldSet([
            new Field('c', FieldType::Text, 'C', required: true, shownWhen: new Condition('a', true)),
            new Field('b', FieldType::Text, 'B', required: true),
            new Field('a', FieldType::Boolean, 'A'),
        ]);
        $validation = new Validator()->validate($set, ['a' => true, 'x' => 1]);

        self::assertSame(['x', 'c', 'b'], array_column($validation->violations, 'field'));
    }

    public function testFormulasReadAHiddenFieldAsOneWithoutValue(): void
    {
        $line = new FieldSet([
            new Field('gift', FieldType::Boolean, 'Gift'),
            new Field('price', FieldType::Decimal, 'Price', shownWhen: new Condition('gift', false)),
        ]);
        $set = new FieldSet([
            new Field('extra', FieldType::Boolean, 'Extra'),
            new Field('double', FieldType::Formula, 'Double', scale: 0, formula: 'coalesce(guests, 1) * 2', shownWhen: new Condition('extra', true)),
            new Field('guests', FieldType::Integer, 'Guests', shownWhen: new Condition('extra', true)),
            new Field('people', FieldType::Formula, 'People', scale: 0, formula: '1 + coalesce(guests, 0) + coalesce(double, 0)'),
            new Field('total', FieldType::Formula, 'Total', formula: 'sum(lines.price)'),
        ], [new Relation('lines', $line)]);
        $validator = new Validator();
        $lines = array_map(static fn (bool $gift): Record => $validator->validate($line, ['gift' => $gift, 'price' => '5'])->record(), [true, false]);

        $record = $validator->validate($set, ['extra' => false, 'guests' => 4, 'double' => 1], ['lines' => $lines], ['guests' => 3])->record();
        self::assertSame([null, 1, 5.0], [$record->get('double'), $record->get('people'), $record->get('total')]);

        $record = $validator->validate($set, ['extra' => true, 'guests' => 4], ['lines' => $lines])->record();
        self::assertSame([8, 13], [$record->get('double'), $record->get('people')]);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string, string}>
     */
    public static function refusals(): iterable
    {
        $on = static fn (string $field, int|float|string|bool ...$values): Condition => new Condition($field, ...$values);
        yield 'no value' => [static fn (): Condition => $on('a'), 'from 1 to 1000 values', 'a'];
        yield 'too many values' => [static fn (): Condition => $on('a', ...range(1, 1_001)), 'from 1 to 1000 values', 'a'];
        yield 'unknown field' => [static fn (): FieldSet => new FieldSet([new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 1))]), 'reads "a", which the field set does not have', 'b'];
        yield 'itself' => [static fn (): FieldSet => new FieldSet([new Field('b', FieldType::Text, 'B', shownWhen: $on('b', 'x'))]), 'depends on itself: b → b.', 'b'];
        yield 'loop' => [static fn (): FieldSet => new FieldSet([
            new Field('d', FieldType::Text, 'D', shownWhen: $on('a', 'x')),
            new Field('a', FieldType::Text, 'A', shownWhen: $on('b', 'x')),
            new Field('b', FieldType::Text, 'B', shownWhen: $on('c', 'x')),
            new Field('c', FieldType::Text, 'C', shownWhen: $on('a', 'x')),
        ]), 'depends on itself: d → a → b → c → a.', 'd'];
        yield 'formula' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Formula, 'A', formula: '1'), new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 1))]), 'never reads a formula nor a secret field', 'b'];
        yield 'secret' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Text, 'A', visibility: Visibility::Secret), new Field('b', FieldType::Text, 'B', visibility: Visibility::Secret, shownWhen: $on('a', 'x'))]), 'never reads a formula nor a secret field', 'b'];
        yield 'internal, read by a public field' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Text, 'A', visibility: Visibility::Internal), new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 'x'))]), 'which is internal', 'b'];
        yield 'another permission' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: 'p'), new Field('b', FieldType::Text, 'B', visibility: Visibility::Restricted, permission: 'q', shownWhen: $on('a', 'x'))]), 'which is restricted', 'b'];
        yield 'restricted, read by a secret field' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: 'p'), new Field('b', FieldType::Text, 'B', visibility: Visibility::Secret, shownWhen: $on('a', 'x'))]), 'which is restricted', 'b'];
        yield 'not a choice' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Choice, 'A', choices: ['x']), new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 'x', 'y'))]), 'a value that "a" does not accept', 'b'];
        yield 'not one of several choices' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::MultiChoice, 'A', choices: ['x']), new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 'y'))]), 'a value that "a" does not accept', 'b'];
        yield 'out of bounds' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Integer, 'A', max: 3), new Field('b', FieldType::Text, 'B', shownWhen: $on('a', 4))]), 'a value that "a" does not accept', 'b'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('refusals')]
    public function testRefusesAConditionThatCannotHold(callable $build, string $message, string $field): void
    {
        try {
            $build();
            self::fail('The condition was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertStringContainsString($message, $invalidDefinition->getMessage());
            self::assertSame($field, $invalidDefinition->field);
        }
    }

    public function testAcceptsAConditionOfTheSameAudience(): void
    {
        $set = new FieldSet([
            new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: 'p'),
            new Field('b', FieldType::Text, 'B', visibility: Visibility::Restricted, permission: 'p', shownWhen: new Condition('a', 'x')),
            new Field('c', FieldType::Text, 'C', visibility: Visibility::Internal),
            new Field('d', FieldType::Text, 'D', visibility: Visibility::Internal, shownWhen: new Condition('c', ...array_map(strval(...), range(1, 1_000)))),
        ]);

        self::assertSame(['a', 'b', 'c', 'd'], $set->conditionOrder);
    }

    public function testTheValuesAreAListWhateverTheirKeys(): void
    {
        self::assertSame(['x', 'y'], new Condition('a', ...['first' => 'x', 'second' => 'y'])->values);
    }

    public function testAnOptionalSetAsksForNothing(): void
    {
        $set = $this->diet()->withRelation(new Relation('guests', $this->diet()));

        self::assertFalse(new Validator()->validate($set, [])->isValid());
        self::assertTrue(new Validator()->validate($set->optional(), [])->isValid());
        self::assertSame($set->relations, $set->optional()->relations);
        self::assertSame($set->conditionOrder, $set->optional()->conditionOrder);
    }

    public function testAnUnknownFieldIsNeitherShownNorHidden(): void
    {
        $record = new Validator()->validate($this->diet(), ['diet' => 'none'])->record();

        $this->expectException(InvalidInput::class);
        $record->isShown('unknown');
    }

    private function diet(): FieldSet
    {
        return new FieldSet([
            new Field('diet', FieldType::Choice, 'Diet', required: true, choices: ['none', 'allergy']),
            new Field('allergy', FieldType::Text, 'Allergy', required: true, shownWhen: new Condition('diet', 'allergy')),
            new Field('severity', FieldType::Integer, 'Severity', default: 1, shownWhen: new Condition('allergy', 'nuts')),
        ]);
    }
}
