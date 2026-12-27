<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use DateTimeImmutable;
use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Formula;
use Phil\CustomFields\Internal\Normalizer;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Field::class)]
#[CoversClass(InvalidDefinition::class)]
#[CoversClass(FieldType::class)]
#[CoversClass(Normalizer::class)]
final class FieldTest extends TestCase
{
    public function testAFieldKeepsWhatItIsGiven(): void
    {
        $field = new Field('size', FieldType::Choice, 'Size', true, 'M', ['S', 'M', 'L'], visibility: Visibility::Restricted, permission: 'catalogue.edit', section: 'Details');

        self::assertSame('size', $field->key);
        self::assertSame(FieldType::Choice, $field->type);
        self::assertSame('Size', $field->label);
        self::assertTrue($field->required);
        self::assertSame('M', $field->default);
        self::assertSame(['S', 'M', 'L'], $field->choices);
        self::assertNull($field->min);
        self::assertNull($field->max);
        self::assertSame(2, $field->scale);
        self::assertNull($field->formula);
        self::assertSame(Visibility::Restricted, $field->visibility);
        self::assertSame('catalogue.edit', $field->permission);
        self::assertSame('Details', $field->section);
    }

    public function testAFieldHasSensibleDefaults(): void
    {
        $field = new Field('name', FieldType::Text, 'Name');

        self::assertFalse($field->required);
        self::assertNull($field->default);
        self::assertSame([], $field->choices);
        self::assertSame(Visibility::Public, $field->visibility);
        self::assertNull($field->permission);
        self::assertNull($field->section);
        self::assertSame(255, $field->maxLength());
        self::assertSame(65_535, new Field('bio', FieldType::LongText, 'Bio')->maxLength());
        self::assertSame(12, new Field('bio', FieldType::LongText, 'Bio', max: 12)->maxLength());
    }

    public function testTheDefaultIsReadAsTheType(): void
    {
        self::assertSame('12.50', new Field('price', FieldType::Decimal, 'Price', default: 12.5)->default);
        self::assertSame(3, new Field('seats', FieldType::Integer, 'Seats', default: '3')->default);
        self::assertTrue(new Field('active', FieldType::Boolean, 'Active', default: 'true')->default);
        self::assertSame('2026-11-29', new Field('start', FieldType::Date, 'Start', default: new DateTimeImmutable('2026-11-29 15:00'))->default);
        self::assertSame(['b', 'a'], new Field('tags', FieldType::MultiChoice, 'Tags', default: ['b', 'a'], choices: ['a', 'b'])->default);
        self::assertNull(new Field('name', FieldType::Text, 'Name', default: '')->default);
        self::assertNull(new Field('tags', FieldType::MultiChoice, 'Tags', default: [], choices: ['a'])->default);
        self::assertSame(['1', '2'], new Field('numbers', FieldType::MultiChoice, 'Numbers', default: ['1', '2'], choices: ['1', '2'])->default);
    }

    public function testAFormulaFieldParsesItsFormula(): void
    {
        $field = new Field('total', FieldType::Formula, 'Total', scale: 0, formula: 'price * 2', visibility: Visibility::Internal);

        self::assertInstanceOf(Formula::class, $field->formula);
        self::assertSame('price * 2', $field->formula->source);
        self::assertSame(0, $field->scale);
        self::assertSame(10, new Field('ratio', FieldType::Decimal, 'Ratio', scale: 10)->scale);
    }

    public function testTheBoundsAtTheirLimits(): void
    {
        self::assertSame(65_535, new Field('a', FieldType::Text, 'A', min: 0, max: 65_535)->max);
        self::assertSame(1_000_000, new Field('a', FieldType::LongText, 'A', max: 1_000_000)->max);
        self::assertSame(2, new Field('a', FieldType::MultiChoice, 'A', choices: ['x', 'y'], min: 2, max: 2)->max);
        self::assertSame(-1.5, new Field('a', FieldType::Decimal, 'A', min: -1.5, max: -1.5)->min);
        self::assertSame('2026-01-01', new Field('a', FieldType::Date, 'A', min: '2026-01-01', max: '2026-01-01')->min);
        self::assertSame(1, new Field('a', FieldType::Integer, 'A', min: 1)->min);
        self::assertSame(1, new Field('a', FieldType::Integer, 'A', max: 1)->max);
        self::assertSame(str_repeat('a', 63), new Field(str_repeat('a', 63), FieldType::Text, 'A')->key);
        self::assertSame(str_repeat('é', 255), new Field('a', FieldType::Text, str_repeat('é', 255))->label);
        self::assertSame(str_repeat('é', 255), new Field('a', FieldType::Text, 'A', section: str_repeat('é', 255))->section);
        self::assertSame(str_repeat('p', 255), new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: str_repeat('p', 255))->permission);
        self::assertCount(1_000, new Field('a', FieldType::Choice, 'A', choices: array_map(strval(...), range(1, 1_000)))->choices);
        self::assertSame([str_repeat('é', 255)], new Field('a', FieldType::Choice, 'A', choices: [str_repeat('é', 255)])->choices);
        self::assertSame('a1_b', new Field('a1_b', FieldType::Text, 'A')->key);
    }

    /**
     * @return iterable<string, array{callable(): Field, string}>
     */
    public static function provideInvalidFields(): iterable
    {
        yield 'upper case key' => [static fn (): Field => new Field('Name', FieldType::Text, 'Name'), 'A key is'];
        yield 'key from a digit' => [static fn (): Field => new Field('1a', FieldType::Text, 'A'), 'A key is'];
        yield 'key with a dash' => [static fn (): Field => new Field('a-b', FieldType::Text, 'A'), 'A key is'];
        yield 'key with a new line' => [static fn (): Field => new Field("a\n", FieldType::Text, 'A'), 'A key is'];
        yield 'long key' => [static fn (): Field => new Field(str_repeat('a', 64), FieldType::Text, 'A'), 'A key is'];
        yield 'reserved key' => [static fn (): Field => new Field('null', FieldType::Text, 'A'), 'A key is'];
        yield 'empty label' => [static fn (): Field => new Field('a', FieldType::Text, ' '), 'A label is'];
        yield 'long label' => [static fn (): Field => new Field('a', FieldType::Text, str_repeat('a', 256)), 'A label is'];
        yield 'label not UTF-8' => [static fn (): Field => new Field('a', FieldType::Text, "\xFF"), 'A label is'];
        yield 'empty section' => [static fn (): Field => new Field('a', FieldType::Text, 'A', section: ''), 'A section is'];
        yield 'permission without restriction' => [static fn (): Field => new Field('a', FieldType::Text, 'A', permission: 'x'), 'Only a restricted field'];
        yield 'restriction without permission' => [static fn (): Field => new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted), 'names its permission'];
        yield 'blank permission' => [static fn (): Field => new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: ' '), 'names its permission'];
        yield 'long permission' => [static fn (): Field => new Field('a', FieldType::Text, 'A', visibility: Visibility::Restricted, permission: str_repeat('p', 256)), 'names its permission'];
        yield 'choices on a text' => [static fn (): Field => new Field('a', FieldType::Text, 'A', choices: ['x']), 'Only a choice'];
        yield 'choice field without choices' => [static fn (): Field => new Field('a', FieldType::Choice, 'A'), 'from 1 to 1000 choices'];
        yield 'too many choices' => [static fn (): Field => new Field('a', FieldType::MultiChoice, 'A', choices: array_map(strval(...), range(1, 1_001))), 'from 1 to 1000 choices'];
        yield 'empty choice' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', choices: ['']), 'A choice is'];
        yield 'long choice' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', choices: [str_repeat('a', 256)]), 'A choice is'];
        yield 'choice not UTF-8' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', choices: ["\xFF"]), 'A choice is'];
        yield 'choice twice' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', choices: ['x', 'x']), 'The choice "x" is given twice'];
        yield 'bounds on a boolean' => [static fn (): Field => new Field('a', FieldType::Boolean, 'A', min: 1), 'A boolean field has no bounds'];
        yield 'maximum on a choice' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', choices: ['x'], max: 1), 'A choice field has no bounds'];
        yield 'negative length' => [static fn (): Field => new Field('a', FieldType::Text, 'A', min: -1), 'whole numbers from 0 to 65535'];
        yield 'text too long' => [static fn (): Field => new Field('a', FieldType::Text, 'A', max: 65_536), 'whole numbers from 0 to 65535'];
        yield 'long text too long' => [static fn (): Field => new Field('a', FieldType::LongText, 'A', max: 1_000_001), 'whole numbers from 0 to 1000000'];
        yield 'more choices than there are' => [static fn (): Field => new Field('a', FieldType::MultiChoice, 'A', choices: ['x'], max: 2), 'whole numbers from 0 to 1'];
        yield 'fractional length' => [static fn (): Field => new Field('a', FieldType::Text, 'A', max: 1.5), 'whole numbers'];
        yield 'maximum of zero' => [static fn (): Field => new Field('a', FieldType::Text, 'A', max: 0), 'A maximum of 0'];
        yield 'length minimum above maximum' => [static fn (): Field => new Field('a', FieldType::Text, 'A', min: 3, max: 2), 'The minimum is above the maximum'];
        yield 'number bound as text' => [static fn (): Field => new Field('a', FieldType::Integer, 'A', min: '1'), 'finite numbers'];
        yield 'infinite bound' => [static fn (): Field => new Field('a', FieldType::Decimal, 'A', max: \INF), 'finite numbers'];
        yield 'number minimum above maximum' => [static fn (): Field => new Field('a', FieldType::Decimal, 'A', min: 2, max: 1.5), 'The minimum is above the maximum'];
        yield 'date bound not a date' => [static fn (): Field => new Field('a', FieldType::Date, 'A', min: '2026-02-30'), 'YYYY-MM-DD dates'];
        yield 'date bound as number' => [static fn (): Field => new Field('a', FieldType::Date, 'A', max: 2026), 'YYYY-MM-DD dates'];
        yield 'dates in the wrong order' => [static fn (): Field => new Field('a', FieldType::Date, 'A', min: '2026-02-02', max: '2026-02-01'), 'The minimum comes after the maximum'];
        yield 'scale on a text' => [static fn (): Field => new Field('a', FieldType::Text, 'A', scale: 3), 'Only a decimal or formula field has a scale'];
        yield 'negative scale' => [static fn (): Field => new Field('a', FieldType::Decimal, 'A', scale: -1), 'A scale goes from 0 to 10'];
        yield 'scale too large' => [static fn (): Field => new Field('a', FieldType::Formula, 'A', scale: 11, formula: '1'), 'A scale goes from 0 to 10'];
        yield 'formula on a number' => [static fn (): Field => new Field('a', FieldType::Integer, 'A', formula: '1'), 'Only a formula field has a formula'];
        yield 'formula field without formula' => [static fn (): Field => new Field('a', FieldType::Formula, 'A'), 'needs its formula'];
        yield 'required formula' => [static fn (): Field => new Field('a', FieldType::Formula, 'A', true, formula: '1'), 'never required'];
        yield 'secret formula' => [static fn (): Field => new Field('a', FieldType::Formula, 'A', formula: '1', visibility: Visibility::Secret), 'never secret'];
        yield 'formula that does not parse' => [static fn (): Field => new Field('a', FieldType::Formula, 'A', formula: '1 +'), 'The formula does not parse: The formula ends'];
        yield 'default of a formula' => [static fn (): Field => new Field('a', FieldType::Formula, 'A', default: 1, formula: '1'), 'no default'];
        yield 'default of a secret' => [static fn (): Field => new Field('a', FieldType::Text, 'A', default: 'x', visibility: Visibility::Secret), 'no default'];
        yield 'default not a choice' => [static fn (): Field => new Field('a', FieldType::Choice, 'A', default: 'z', choices: ['x']), 'The default is refused \(not_a_choice\)'];
        yield 'default too long' => [static fn (): Field => new Field('a', FieldType::Text, 'A', default: 'abc', max: 2), 'The default is refused \(too_long\)'];
    }

    /**
     * @param callable(): Field $build
     */
    #[DataProvider('provideInvalidFields')]
    public function testItRefuses(callable $build, string $message): void
    {
        try {
            $build();
            self::fail('The field was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertMatchesRegularExpression('/'.$message.'/', $invalidDefinition->getMessage());
            self::assertNotNull($invalidDefinition->field);
            self::assertNull($invalidDefinition->kit);
        }
    }

    public function testTheErrorNamesTheFieldAndKeepsTheParseError(): void
    {
        try {
            new Field('total', FieldType::Formula, 'Total', formula: '(');
            self::fail('The field was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame('total', $invalidDefinition->field);
            self::assertInstanceOf(InvalidFormula::class, $invalidDefinition->getPrevious());
        }
    }

    public function testTheTypesSayWhatFormulasRead(): void
    {
        $readable = array_values(array_filter(FieldType::cases(), static fn (FieldType $type): bool => $type->isReadableByFormulas()));
        $numeric = array_values(array_filter(FieldType::cases(), static fn (FieldType $type): bool => $type->isNumeric()));

        self::assertSame([FieldType::Integer, FieldType::Decimal, FieldType::Boolean, FieldType::Formula], $readable);
        self::assertSame([FieldType::Integer, FieldType::Decimal, FieldType::Formula], $numeric);
        self::assertTrue(Normalizer::isDate('2024-02-29'));
        self::assertFalse(Normalizer::isDate('2023-02-29'));
        self::assertFalse(Normalizer::isDate("2024-02-28\n"));
        self::assertFalse(Normalizer::isDate('x2024-02-28'));
        self::assertFalse(Normalizer::isDate('2024-02-28x'));
        self::assertFalse(Normalizer::isDate('0000-02-30'));
        self::assertTrue(Normalizer::isDate('0004-02-29'));
        self::assertFalse(Normalizer::isDate('0003-02-29'));
    }

    public function testADateFieldTakesOneBoundOnly(): void
    {
        self::assertSame('2026-01-01', new Field('a', FieldType::Date, 'A', min: '2026-01-01')->min);
        self::assertSame('2026-12-31', new Field('a', FieldType::Date, 'A', max: '2026-12-31')->max);
    }

    public function testADefinitionKeepsNoCode(): void
    {
        self::assertSame(0, InvalidDefinition::because('x')->getCode());
    }

    public function testAFieldIsDeprecatedOnceAVersionRemovesIt(): void
    {
        $kept = new Field('a', FieldType::Text, 'A');
        $removed = new Field('b', FieldType::Text, 'B', required: true, removedIn: '3.0');

        self::assertFalse($kept->isDeprecated());
        self::assertTrue($removed->isDeprecated());
        self::assertSame([$removed], new FieldSet([$kept, $removed])->deprecated());
    }

    public function testTheVersionThatRemovesAFieldIsText(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIsOrContains('A version is UTF-8 text of 1 to 255 characters.');

        new Field('a', FieldType::Text, 'A', removedIn: ' ');
    }

    public function testAnOptionalFieldKeepsEverythingElse(): void
    {
        $field = new Field('a', FieldType::Text, 'A', required: true, max: 3, removedIn: '3.0');

        self::assertEquals(new Field('a', FieldType::Text, 'A', max: 3, removedIn: '3.0'), $field->optional());
        self::assertTrue($field->required);
    }
}
