<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Formula;
use Phil\CustomFields\Internal\Evaluator;
use Phil\CustomFields\Internal\Node\NodeInterface;
use Phil\CustomFields\Internal\Parser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Formula::class)]
#[CoversClass(Parser::class)]
#[CoversClass(Evaluator::class)]
#[CoversClass(InvalidFormula::class)]
final class FormulaTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int|float|bool|null}>
     */
    public static function provideValues(): iterable
    {
        yield 'integer' => ['42', 42];
        yield 'decimal' => ['4.25', 4.25];
        yield 'long digits become a float' => ['1234567890123456789', 1.234567890123456789E18];
        yield 'eighteen digits stay whole' => ['123456789012345678', 123456789012345678];
        yield 'precedence' => ['2 + 3 * 4', 14];
        yield 'left to right' => ['10 - 4 - 3', 3];
        yield 'division left to right' => ['100 / 10 / 5', 2];
        yield 'parentheses' => ['(2 + 3) * 4', 20];
        yield 'division' => ['7 / 2', 3.5];
        yield 'exact division' => ['8 / 2', 4];
        yield 'modulo' => ['7 % 3', 1];
        yield 'float modulo' => ['7.5 % 2', 1.5];
        yield 'modulo by minus one' => ['7 % (-1)', 0];
        yield 'negative modulo' => ['-7 % 3', -1];
        yield 'division by zero' => ['1 / 0', null];
        yield 'division by float zero' => ['1 / 0.0', null];
        yield 'modulo by zero' => ['1 % 0', null];
        yield 'float modulo by zero' => ['1.5 % 0', null];
        yield 'unary minus' => ['-3 + 5', 2];
        yield 'double minus' => ['- -3', 3];
        yield 'minus of a boolean' => ['-true', null];
        yield 'overflow becomes infinite' => ['1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31).' * 1'.str_repeat('0', 31), null];
        yield 'subtraction' => ['5 - 8', -3];
        yield 'multiplication' => ['6 * 7', 42];
        yield 'equal numbers' => ['1 == 1.0', true];
        yield 'different numbers' => ['1 != 2', true];
        yield 'not different' => ['2 != 2', false];
        yield 'not equal' => ['1 == 2', false];
        yield 'greater is not equal' => ['2 == 1', false];
        yield 'equal numbers apart' => ['3 == 3', true];
        yield 'coalesce stops at the first value' => ['coalesce(1, 2)', 1];
        yield 'coalesce skips the nulls before' => ['coalesce(null, 1, null)', 1];
        yield 'less' => ['1 < 2', true];
        yield 'not less' => ['2 < 2', false];
        yield 'less or equal' => ['2 <= 2', true];
        yield 'not less or equal' => ['3 <= 2', false];
        yield 'greater' => ['3 > 2', true];
        yield 'not greater' => ['2 > 2', false];
        yield 'greater or equal' => ['2 >= 2', true];
        yield 'not greater or equal' => ['1 >= 2', false];
        yield 'equal booleans' => ['true == true', true];
        yield 'different booleans' => ['true != false', true];
        yield 'same booleans not different' => ['false != false', false];
        yield 'booleans have no order' => ['true < false', null];
        yield 'a boolean and a number' => ['true == 1', null];
        yield 'null compared' => ['null == null', null];
        yield 'and' => ['true and true', true];
        yield 'and false' => ['true and false', false];
        yield 'false and null' => ['false and null', false];
        yield 'null and false' => ['null and false', false];
        yield 'true and null' => ['true and null', null];
        yield 'or' => ['false or true', true];
        yield 'null or true' => ['null or true', true];
        yield 'false or false' => ['false or false', false];
        yield 'false or null' => ['false or null', null];
        yield 'not' => ['not false', true];
        yield 'not not' => ['not not true', true];
        yield 'not of a number' => ['not 1', null];
        yield 'and binds before or' => ['true or false and false', true];
        yield 'not binds before and' => ['not true and false', false];
        yield 'comparison binds before and' => ['1 < 2 and 3 > 2', true];
        yield 'arithmetic on a boolean' => ['true + 1', null];
        yield 'arithmetic on null' => ['null * 2', null];
        yield 'if true' => ['if(1 < 2, 10, 20)', 10];
        yield 'if false' => ['if(1 > 2, 10, 20)', 20];
        yield 'if null' => ['if(null, 10, 20)', 20];
        yield 'if a number' => ['if(1, 10, 20)', 20];
        yield 'min' => ['min(3, 1, 2)', 1];
        yield 'max' => ['max(3, 1, 2)', 3];
        yield 'min skips null' => ['min(null, 4)', 4];
        yield 'min of nulls' => ['min(null, null)', null];
        yield 'max with a boolean' => ['max(1, true)', null];
        yield 'abs' => ['abs(-4)', 4];
        yield 'abs of a float' => ['abs(-4.5)', 4.5];
        yield 'abs of the smallest integer' => ['abs(-9223372036854775807 - 1)', 9.2233720368547758E18];
        yield 'abs of a boolean' => ['abs(true)', null];
        yield 'floor' => ['floor(4.7)', 4.0];
        yield 'floor of a negative' => ['floor(-4.2)', -5.0];
        yield 'floor of an integer' => ['floor(4)', 4];
        yield 'ceil' => ['ceil(4.2)', 5.0];
        yield 'ceil of an integer' => ['ceil(-4)', -4];
        yield 'round' => ['round(4.5)', 5.0];
        yield 'round to two decimals' => ['round(4.256, 2)', 4.26];
        yield 'round an integer' => ['round(4, 2)', 4];
        yield 'round to ten decimals' => ['round(0.12345678901234, 10)', 0.1234567890];
        yield 'round to eleven decimals' => ['round(1.5, 11)', null];
        yield 'round to negative decimals' => ['round(1.5, -1)', null];
        yield 'round to fractional decimals' => ['round(1.5, 1.5)', null];
        yield 'round a boolean' => ['round(true)', null];
        yield 'coalesce' => ['coalesce(null, 3, 4)', 3];
        yield 'coalesce of nulls' => ['coalesce(null, null)', null];
        yield 'coalesce keeps false' => ['coalesce(false, true)', false];
        yield 'whitespace' => [" 1\t+\n2 ", 3];
        yield 'null' => ['null', null];
    }

    #[DataProvider('provideValues')]
    public function testItComputes(string $source, int|float|bool|null $expected): void
    {
        self::assertSame($expected, Formula::parse($source)->evaluate());
    }

    public function testItReadsTheValuesOfTheRecord(): void
    {
        $formula = Formula::parse('price * quantity + coalesce(shipping, 0)');

        self::assertSame(['price', 'quantity', 'shipping'], $formula->fields);
        self::assertSame([], $formula->aggregates);
        self::assertSame(25.5, $formula->evaluate(['price' => 4.25, 'quantity' => 6]));
        self::assertSame(30.5, $formula->evaluate(['price' => 4.25, 'quantity' => 6, 'shipping' => 5]));
        self::assertNull($formula->evaluate());
        self::assertSame('price * quantity + coalesce(shipping, 0)', $formula->source);
    }

    public function testAFieldReadTwiceIsListedOnce(): void
    {
        self::assertSame(['a', 'b'], Formula::parse('a + b * a')->fields);
    }

    public function testItAggregatesRelatedRecords(): void
    {
        $formula = Formula::parse('sum(lessons.minutes) + count(lessons) + coalesce(avg(lessons.minutes), 0) + min(lessons.minutes) * max(lessons.minutes)');
        $related = ['lessons' => [['minutes' => 10], ['minutes' => 20.5], ['minutes' => null], ['minutes' => true], []]];

        self::assertSame([], $formula->fields);
        self::assertSame([
            ['relation' => 'lessons', 'field' => 'minutes'],
            ['relation' => 'lessons', 'field' => null],
        ], $formula->aggregates);
        self::assertSame(30.5 + 5 + 15.25 + 10 * 20.5, $formula->evaluate([], $related));
    }

    public function testAggregatesOfNoRecords(): void
    {
        self::assertSame(0, Formula::parse('sum(lines.total)')->evaluate());
        self::assertSame(0, Formula::parse('count(lines)')->evaluate());
        self::assertNull(Formula::parse('avg(lines.total)')->evaluate());
        self::assertNull(Formula::parse('min(lines.total)')->evaluate());
        self::assertNull(Formula::parse('max(lines.total)')->evaluate(['lines' => 1], ['lines' => [['total' => null]]]));
        self::assertSame(3, Formula::parse('min(lines.total)')->evaluate([], ['lines' => [['total' => 5], ['total' => 3]]]));
        self::assertSame(5, Formula::parse('max(lines.total)')->evaluate([], ['lines' => [['total' => 5], ['total' => 3]]]));
        self::assertSame(4, Formula::parse('avg(lines.total)')->evaluate([], ['lines' => [['total' => 5], ['total' => 3]]]));
    }

    public function testMinAndMaxStillTakeValuesBesideAggregates(): void
    {
        $formula = Formula::parse('min(a, b) + max(c)');

        self::assertSame(['a', 'b', 'c'], $formula->fields);
        self::assertSame([], $formula->aggregates);
        self::assertSame(11, $formula->evaluate(['a' => 1, 'b' => 2, 'c' => 10]));
    }

    public function testTheBranchNotTakenIsNotComputed(): void
    {
        self::assertSame(1, Formula::parse('if(true, 1, 1 / 0)')->evaluate());
        self::assertSame(2, Formula::parse('if(false, 1 / 0, 2)')->evaluate());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function provideInvalidFormulas(): iterable
    {
        yield 'empty' => ['', 0, 'The formula is empty'];
        yield 'blank' => ['   ', 0, 'The formula is empty'];
        yield 'unknown character' => ['1 + $a', 4, 'Unexpected character'];
        yield 'trailing operator' => ['1 +', 3, 'The formula ends where a value is expected'];
        yield 'two operators' => ['1 + * 2', 4, 'A value is expected'];
        yield 'missing parenthesis' => ['(1 + 2', 6, '"\)" is expected'];
        yield 'extra parenthesis' => ['1 + 2)', 5, 'Unexpected "\)"'];
        yield 'two values' => ['1 2', 2, 'Unexpected "2"'];
        yield 'chained comparison' => ['1 < 2 < 3', 6, 'Unexpected "<"'];
        yield 'unknown function' => ['exec(1)', 0, 'Unknown function "exec"'];
        yield 'upper case function' => ['MIN(1)', 0, 'Unknown function "MIN"'];
        yield 'too few arguments' => ['if(1, 2)', 0, 'if\(\) takes 3 argument\(s\), 2 given'];
        yield 'no argument' => ['abs()', 0, 'abs\(\) takes 1 argument\(s\), 0 given'];
        yield 'too many arguments' => ['round(1, 2, 3)', 0, 'round\(\) takes from 1 to 2 arguments, 3 given'];
        yield 'seventeen arguments' => ['min('.implode(',', range(1, 17)).')', 0, 'min\(\) takes from 1 to 16 arguments, 17 given'];
        yield 'related field outside an aggregate' => ['lessons.minutes', 0, 'only through sum, avg, min or max'];
        yield 'related field beside a value' => ['min(lessons.minutes, 2)', 4, 'only through sum, avg, min or max'];
        yield 'sum of a value' => ['sum(3)', 4, 'sum\(\) takes one field of related records'];
        yield 'sum of a plain field' => ['sum(minutes)', 4, 'sum\(\) takes one field of related records'];
        yield 'sum of two fields' => ['sum(a.b, c.d)', 4, 'sum\(\) takes one field of related records'];
        yield 'avg of a dotted number' => ['avg(a.1)', 4, 'avg\(\) takes one field of related records'];
        yield 'sum without closing' => ['sum(a.b', 4, 'sum\(\) takes one field of related records'];
        yield 'sum with a dot only' => ['sum(a.', 4, 'sum\(\) takes one field of related records'];
        yield 'sum of a name only' => ['sum(a', 4, 'sum\(\) takes one field of related records'];
        yield 'sum of a comma' => ['sum(a,b)', 4, 'sum\(\) takes one field of related records'];
        yield 'count of a field' => ['count(a.b)', 6, 'count\(\) takes the name of one relation'];
        yield 'count of a number' => ['count(1)', 6, 'count\(\) takes the name of one relation'];
        yield 'count without closing' => ['count(a', 6, 'count\(\) takes the name of one relation'];
        yield 'count of nothing' => ['count()', 6, 'count\(\) takes the name of one relation'];
        yield 'keyword first' => ['and 1', 0, '"and" needs a value before it'];
        yield 'or alone' => ['1 + or', 4, '"or" needs a value before it'];
        yield 'not alone' => ['1 + not', 4, '"not" needs a value before it'];
        yield 'a dotted number in a minimum' => ['min(1.x)', 5, '"\)" is expected'];
        yield 'not after a value' => ['1 not', 2, 'Unexpected "not"'];
        yield 'long number' => [str_repeat('1', 33), 0, 'A number has at most 32 characters'];
        yield 'long name' => [str_repeat('a', 65), 0, 'A name has at most 64 characters'];
        yield 'too long' => [str_repeat('1+', 512).'1', 1024, 'at most 1024 bytes'];
        yield 'too deep' => [str_repeat('(', 33).'1'.str_repeat(')', 33), 33, 'nests at most 32 levels'];
        yield 'too deep negations' => [str_repeat('-', 33).'1', 33, 'nests at most 32 levels'];
        yield 'too deep nots' => [str_repeat('not ', 33).'true', 132, 'nests at most 32 levels'];
        yield 'too deep calls' => [str_repeat('abs(', 33).'1'.str_repeat(')', 33), 132, 'nests at most 32 levels'];
        yield 'too many nodes' => [implode('+', array_fill(0, 129, '1')), 257, 'at most 256 nodes'];
        yield 'too deep aggregate' => [str_repeat('abs(', 32).'sum(a.b)'.str_repeat(')', 32), 132, 'nests at most 32 levels'];
    }

    #[DataProvider('provideInvalidFormulas')]
    public function testItRefuses(string $source, int $offset, string $message): void
    {
        try {
            Formula::parse($source);
            self::fail('The formula was accepted.');
        } catch (InvalidFormula $invalidFormula) {
            self::assertMatchesRegularExpression('/'.$message.'/', $invalidFormula->getMessage());
            self::assertSame($offset, $invalidFormula->offset);
            self::assertStringEndsWith(\sprintf('(at byte %d)', $offset), $invalidFormula->getMessage());
        }
    }

    public function testTheLimitsAreReachable(): void
    {
        self::assertSame(1, Formula::parse(str_repeat('(', 32).'1'.str_repeat(')', 32))->evaluate());
        self::assertSame(-1, Formula::parse(str_repeat('-', 31).'1')->evaluate());
        self::assertSame(128, Formula::parse(implode('+', array_fill(0, 128, '1')))->evaluate());
        self::assertSame(-128, Formula::parse('-('.implode('+', array_fill(0, 128, '1')).')')->evaluate());
        self::assertSame(1, Formula::parse(str_repeat('abs(', 31).'sum(a.b)'.str_repeat(')', 31))->evaluate([], ['a' => [['b' => 1]]]));
        self::assertSame(2, Formula::parse('1'.str_repeat(' ', 1021).'+1')->evaluate());
        self::assertSame(str_repeat('a', 64), Formula::parse(str_repeat('a', 64))->fields[0]);
        self::assertSame(1.0E31, Formula::parse('1'.str_repeat('0', 31))->evaluate());
    }

    public function testNullIsNotAField(): void
    {
        self::assertSame([], Formula::parse('coalesce(null, 1)')->fields);
        self::assertSame([], Formula::parse('null')->fields);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSiblings(): iterable
    {
        yield 'negations' => [implode('+', array_fill(0, 33, '-1'))];
        yield 'nots' => [implode(' and ', array_fill(0, 33, 'not true'))];
        yield 'parentheses' => [implode('+', array_fill(0, 33, '(1)'))];
        yield 'calls' => [implode('+', array_fill(0, 33, 'abs(1)'))];
        yield 'aggregates' => [implode('+', array_fill(0, 33, 'sum(a.b)'))];
    }

    /**
     * What is closed gives back its level: a formula of many siblings is not a formula of many levels.
     */
    #[DataProvider('provideSiblings')]
    public function testSiblingsAreNotLevels(string $source): void
    {
        self::assertSame($source, Formula::parse($source)->source);
    }

    public function testTheAggregatesAreToldApart(): void
    {
        self::assertCount(2, Formula::parse('sum(a.bc) + sum(ab.c)')->aggregates);
        self::assertCount(2, Formula::parse('sum(a.x) + sum(b.x)')->aggregates);
        self::assertCount(1, Formula::parse('sum(a.x) + sum(a.x)')->aggregates);
        self::assertCount(2, Formula::parse('count(a) + sum(a.x)')->aggregates);
    }

    public function testANodeOfAnotherKindComputesNothing(): void
    {
        self::assertNull(Evaluator::evaluate(new class implements NodeInterface {}, [], []));
    }
}
