<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldSet::class)]
#[CoversClass(Relation::class)]
final class FieldSetTest extends TestCase
{
    public function testItKeepsTheFieldsInOrderByKey(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $set = new FieldSet([new Field('b', FieldType::Text, 'B'), new Field('a', FieldType::Text, 'A')], [new Relation('lessons', $lessons)]);

        self::assertSame(['b', 'a'], array_keys($set->fields));
        self::assertSame(['lessons'], array_keys($set->relations));
        self::assertSame($lessons, $set->relations['lessons']->target);
        self::assertSame('lessons', $set->relations['lessons']->name);
        self::assertTrue($set->has('a'));
        self::assertFalse($set->has('c'));
        self::assertSame('A', $set->field('a')->label);
        self::assertSame([], $set->formulaOrder);
    }

    public function testAnUnknownFieldIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('The field set has no field "c".');
        new FieldSet()->field('c');
    }

    public function testItGrowsIntoANewSet(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $set = new FieldSet([new Field('a', FieldType::Integer, 'A')]);
        $related = $set->withRelation(new Relation('lessons', $lessons));
        $grown = $related->with(new Field('b', FieldType::Formula, 'B', formula: 'a + sum(lessons.minutes)'), new Field('c', FieldType::Text, 'C'));
        $more = $grown->withRelation(new Relation('steps', $lessons));

        self::assertSame(['a'], array_keys($set->fields));
        self::assertSame([], $set->relations);
        self::assertSame(['a'], array_keys($related->fields));
        self::assertSame(['a', 'b', 'c'], array_keys($grown->fields));
        self::assertSame(['lessons'], array_keys($grown->relations));
        self::assertSame(['b'], $grown->formulaOrder);
        self::assertSame(['a', 'b', 'c'], array_keys($more->fields));
        self::assertSame(['lessons', 'steps'], array_keys($more->relations));
    }

    public function testTheLimitsAreReachable(): void
    {
        $fields = array_map(static fn (int $i): Field => new Field('f'.$i, FieldType::Text, 'F'), range(1, 500));
        $relations = array_map(static fn (int $i): Relation => new Relation('r'.$i, new FieldSet()), range(1, 32));

        self::assertCount(500, new FieldSet($fields)->fields);
        self::assertCount(32, new FieldSet([], $relations)->relations);
    }

    /**
     * @return iterable<string, array{callable(): FieldSet, string, ?string}>
     */
    public static function provideInvalidSets(): iterable
    {
        yield 'too many fields' => [static fn (): FieldSet => new FieldSet(array_map(static fn (int $i): Field => new Field('f'.$i, FieldType::Text, 'F'), range(1, 501))), 'at most 500 fields', null];
        yield 'too many relations' => [static fn (): FieldSet => new FieldSet([], array_map(static fn (int $i): Relation => new Relation('r'.$i, new FieldSet()), range(1, 33))), 'at most 32 relations', null];
        yield 'key twice' => [static fn (): FieldSet => new FieldSet([new Field('a', FieldType::Text, 'A'), new Field('a', FieldType::Integer, 'A')]), 'The key "a" is given twice', 'a'];
        yield 'relation twice' => [static fn (): FieldSet => new FieldSet([], [new Relation('r', new FieldSet()), new Relation('r', new FieldSet())]), 'The name "r" is given twice', 'r'];
        yield 'relation named as a field' => [static fn (): FieldSet => new FieldSet([new Field('r', FieldType::Text, 'R')], [new Relation('r', new FieldSet())]), 'The name "r" is given twice', 'r'];
        yield 'unknown field' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'x + 1')]), 'reads "x", which the field set does not have', 't'];
        yield 'text field' => [static fn (): FieldSet => new FieldSet([new Field('x', FieldType::Text, 'X'), new Field('t', FieldType::Formula, 'T', formula: 'x')]), 'reads "x", a text field', 't'];
        yield 'secret field' => [static fn (): FieldSet => new FieldSet([new Field('x', FieldType::Integer, 'X', visibility: Visibility::Secret), new Field('t', FieldType::Formula, 'T', formula: 'x')]), 'reads "x", a secret field', 't'];
        yield 'unknown relation' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'count(r)')]), 'aggregates "r", which the field set does not relate', 't'];
        yield 'unknown related field' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'sum(r.x)')], [new Relation('r', new FieldSet())]), 'aggregates "r.x", which the related field set does not have', 't'];
        yield 'related boolean' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'sum(r.x)')], [new Relation('r', new FieldSet([new Field('x', FieldType::Boolean, 'X')]))]), 'aggregates "r.x", which is not a number', 't'];
        yield 'related secret' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'max(r.x)')], [new Relation('r', new FieldSet([new Field('x', FieldType::Integer, 'X', visibility: Visibility::Secret)]))]), 'reads "r.x", a secret field', 't'];
        yield 'self reference' => [static fn (): FieldSet => new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 't + 1')]), 'depends on itself: t → t', 't'];
        yield 'cycle' => [static fn (): FieldSet => new FieldSet([
            new Field('a', FieldType::Formula, 'A', formula: 'b'),
            new Field('b', FieldType::Formula, 'B', formula: 'c'),
            new Field('c', FieldType::Formula, 'C', formula: 'a'),
        ]), 'depends on itself: a → b → c → a', 'a'];
        yield 'public formula of an internal field' => [static fn (): FieldSet => new FieldSet([
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('margin', FieldType::Formula, 'Margin', formula: 'cost * 2'),
        ]), 'reads a field that is internal', 'margin'];
        yield 'restricted formula of an internal field' => [static fn (): FieldSet => new FieldSet([
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('margin', FieldType::Formula, 'Margin', formula: 'cost * 2', visibility: Visibility::Restricted, permission: 'p'),
        ]), 'reads a field that is internal', 'margin'];
        yield 'formula with another permission' => [static fn (): FieldSet => new FieldSet([
            new Field('salary', FieldType::Decimal, 'Salary', visibility: Visibility::Restricted, permission: 'hr'),
            new Field('bonus', FieldType::Formula, 'Bonus', formula: 'salary / 10', visibility: Visibility::Restricted, permission: 'sales'),
        ]), 'reads a field that is restricted', 'bonus'];
        yield 'fields of different audiences' => [static fn (): FieldSet => new FieldSet([
            new Field('salary', FieldType::Decimal, 'Salary', visibility: Visibility::Restricted, permission: 'hr'),
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('total', FieldType::Formula, 'Total', formula: 'salary + cost', visibility: Visibility::Internal),
        ]), 'reads fields seen by different people', 'total'];
        yield 'public formula of an internal formula' => [static fn (): FieldSet => new FieldSet([
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('double', FieldType::Formula, 'Double', formula: 'cost * 2', visibility: Visibility::Internal),
            new Field('shown', FieldType::Formula, 'Shown', formula: 'double + 1'),
        ]), 'reads a field that is internal', 'shown'];
        yield 'public aggregate of a restricted related field' => [static fn (): FieldSet => new FieldSet(
            [new Field('t', FieldType::Formula, 'T', formula: 'sum(r.x)')],
            [new Relation('r', new FieldSet([new Field('x', FieldType::Integer, 'X', visibility: Visibility::Restricted, permission: 'p')]))],
        ), 'reads a field that is restricted', 't'];
        yield 'bad relation name' => [static fn (): FieldSet => new FieldSet([], [new Relation('Lessons', new FieldSet())]), 'A relation name is', 'Lessons'];
        yield 'relation name with a symbol' => [static fn (): FieldSet => new FieldSet([], [new Relation('lessons!', new FieldSet())]), 'A relation name is', 'lessons!'];
        yield 'relation name with a new line' => [static fn (): FieldSet => new FieldSet([], [new Relation("lessons\n", new FieldSet())]), 'A relation name is', "lessons\n"];
        yield 'reserved relation name' => [static fn (): FieldSet => new FieldSet([], [new Relation('not', new FieldSet())]), 'A relation name is', 'not'];
    }

    /**
     * @param callable(): FieldSet $build
     */
    #[DataProvider('provideInvalidSets')]
    public function testItRefuses(callable $build, string $message, ?string $field): void
    {
        try {
            $build();
            self::fail('The field set was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertStringContainsString($message, $invalidDefinition->getMessage());
            self::assertSame($field, $invalidDefinition->field);
        }
    }

    public function testAFormulaSeenByTheSamePeopleIsAccepted(): void
    {
        $set = new FieldSet([
            new Field('salary', FieldType::Decimal, 'Salary', visibility: Visibility::Restricted, permission: 'hr'),
            new Field('weeks', FieldType::Integer, 'Weeks'),
            new Field('weekly', FieldType::Formula, 'Weekly', formula: 'salary / weeks + salary', visibility: Visibility::Restricted, permission: 'hr'),
            new Field('cost', FieldType::Decimal, 'Cost', visibility: Visibility::Internal),
            new Field('double', FieldType::Formula, 'Double', formula: 'cost * 2 + weeks', visibility: Visibility::Internal),
            new Field('hidden', FieldType::Formula, 'Hidden', formula: 'weeks * 2', visibility: Visibility::Internal),
            new Field('public', FieldType::Formula, 'Public', formula: 'weeks + count(r) + sum(r.x)'),
        ], [new Relation('r', new FieldSet([new Field('x', FieldType::Formula, 'X', formula: '1')]))]);

        self::assertSame(['weekly', 'double', 'hidden', 'public'], $set->formulaOrder);
    }

    public function testADiamondIsNotACycle(): void
    {
        $set = new FieldSet([
            new Field('d', FieldType::Formula, 'D', formula: 'b + c'),
            new Field('b', FieldType::Formula, 'B', formula: 'a'),
            new Field('c', FieldType::Formula, 'C', formula: 'a * 2'),
            new Field('a', FieldType::Formula, 'A', formula: 'x'),
            new Field('x', FieldType::Integer, 'X'),
        ]);

        self::assertSame(['a', 'b', 'c', 'd'], $set->formulaOrder);
    }

    public function testItGrowsFromSeveralFields(): void
    {
        $set = new FieldSet([new Field('a', FieldType::Text, 'A'), new Field('b', FieldType::Text, 'B')]);

        self::assertSame(['a', 'b', 'c'], array_keys($set->with(new Field('c', FieldType::Text, 'C'))->fields));
        self::assertSame(['a', 'b'], array_keys($set->with()->fields));
    }

    public function testEveryAggregateIsCheckedAfterACount(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIsOrContains('aggregates "r.zz", which the related field set does not have');
        new FieldSet([new Field('t', FieldType::Formula, 'T', formula: 'count(r) + sum(r.zz)')], [new Relation('r', new FieldSet())]);
    }

    public function testEveryFieldReadIsSeenAfterAPublicOne(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIsOrContains('The formula reads a field that is restricted');
        new FieldSet([
            new Field('a', FieldType::Integer, 'A'),
            new Field('b', FieldType::Integer, 'B', visibility: Visibility::Restricted, permission: 'p'),
            new Field('c', FieldType::Formula, 'C', formula: 'a + b'),
        ]);
    }

    public function testACycleIsReportedOnTheFieldThatStartedTheVisit(): void
    {
        try {
            new FieldSet([
                new Field('x', FieldType::Formula, 'X', formula: 'a + 1'),
                new Field('a', FieldType::Formula, 'A', formula: 'b + 1'),
                new Field('b', FieldType::Formula, 'B', formula: 'a + 1'),
            ]);
            self::fail('The cycle was accepted.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame('x', $invalidDefinition->field);
            self::assertStringContainsString('x → a → b → a', $invalidDefinition->getMessage());
        }
    }
}
