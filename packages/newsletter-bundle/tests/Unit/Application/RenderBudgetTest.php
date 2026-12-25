<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use ArrayIterator;
use ArrayObject;
use ErrorException;
use Generator;
use InvalidArgumentException;
use Phil\NewsletterBundle\Application\Content\BudgetedExpression;
use Phil\NewsletterBundle\Application\Content\RenderBudget;
use Phil\NewsletterBundle\Application\Content\RenderBudgetVisitor;
use Phil\NewsletterBundle\Application\Content\SandboxedTemplates;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Markup;

/**
 * A template spends its budget while it renders, before the output is measured: each string holds at most a megabyte,
 * all of them together at most 16, and loops walk at most 10 000 items, unless the budget is built with others.
 */
#[CoversClass(RenderBudget::class)]
#[CoversClass(RenderBudgetVisitor::class)]
#[CoversClass(BudgetedExpression::class)]
#[CoversClass(SandboxedTemplates::class)]
final class RenderBudgetTest extends TestCase
{
    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('overspending')]
    public function testATemplateThatWouldExhaustTheWorkerIsRefusedWhileItRenders(string $source, array $context, string $message): void
    {
        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('The template cannot be rendered: '.$message);

        new SandboxedTemplates()->render($source, $context);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function overspending(): iterable
    {
        $value = 'A value of a template holds at most 1048576 bytes.';
        $spent = 'A template produces at most 16777216 bytes in all.';
        $loops = 'The loops of a template walk at most 10000 items.';
        $half = str_repeat('x', 600_000);
        $thirty = array_fill(0, 30, 1);

        yield 'a string doubled, never written' => ['{% set a = "xxxxxxxxxxxxxxxx" %}'.str_repeat('{% set a = a ~ a %}', 17), [], $value];
        yield 'a string doubled by interpolation' => ['{% set a = "xxxxxxxxxxxxxxxx" %}'.str_repeat('{% set a = "#{a}#{a}" %}', 17), [], $value];
        yield 'a string doubled by a filter' => ['{% set a = half|replace({"x": "xx"}) %}', ['half' => $half], $value];
        yield 'a replacement multiplied' => ['{% set a = "xxxxxxxxxx"|replace({"x": half}) %}', ['half' => $half], $value];
        yield 'a replacement by a traversable' => ['{% set a = "xx"|replace(map) %}', ['map' => new ArrayIterator(['x' => $half])], $value];
        yield 'a list joined' => ['{% set a = [half, half]|join %}', ['half' => $half], $value];
        yield 'a traversable joined' => ['{% set a = list|join %}', ['list' => new ArrayIterator([$half, $half])], $value];
        yield 'a list joined by a long glue' => ['{% set a = ["a", "b", "c"]|join(half) %}', ['half' => $half], $value];
        yield 'a list joined with a long last glue' => ['{% set a = ["a", "b", "c"]|join(",", half) %}', ['half' => $half], $value];
        yield 'a markup joined' => ['{% set a = [markup, markup]|join %}', ['markup' => new Markup($half, 'UTF-8')], $value];
        $decimals = 'The "number_format" filter writes at most 100 decimals.';
        yield 'too many decimals' => ['{% set a = 1|number_format(2000000) %}', [], $decimals];
        yield 'too many decimals, as text' => ['{% set a = 1|number_format("2000000") %}', [], $decimals];
        yield 'more decimals than an integer holds' => ['{% set a = 1|number_format(1e300) %}', [], $decimals];
        yield 'one decimal too many' => ['{% set a = 1|number_format(101) %}', [], $decimals];
        yield 'a number with a long thousands separator' => ['{% set a = 1234567|number_format(0, ".", half) %}', ['half' => $half], $value];
        yield 'a number with a long decimal point' => ['{% set a = 1|number_format(1, half ~ half) %}', ['half' => $half], $value];
        yield 'many values, each short' => ['{% for i in thirty %}{% set a = half ~ "" %}{% endfor %}', ['half' => $half, 'thirty' => $thirty], $spent];
        yield 'a block captured, never written' => ['{% set a %}{% for i in thirty %}{{ half }}{% endfor %}{% endset %}', ['half' => $half, 'thirty' => $thirty], $spent];
        yield 'a constant written in a loop' => ['{% for i in many %}{{ "'.str_repeat('t', 65_536).'" }}{% endfor %}', ['many' => array_fill(0, 300, 1)], $spent];
        yield 'text of the template in a loop' => ['{% for i in many %}'.str_repeat('t', 65_536).'{% endfor %}', ['many' => array_fill(0, 300, 1)], $spent];
        yield 'loops nested' => ['{% for a in list %}{% for b in list %}{% endfor %}{% endfor %}', ['list' => array_fill(0, 101, 1)], $loops];
        yield 'a traversable that cannot count' => ['{% for a in items %}{% endfor %}', ['items' => self::limited(20_000)], $loops];
        yield 'a traversable that counts' => ['{% for a in items %}{% endfor %}', ['items' => new ArrayIterator(array_fill(0, 10_001, 1))], $loops];
    }

    public function testATemplateWithinItsBudgetRendersAsBefore(): void
    {
        $sandbox = new SandboxedTemplates();
        $half = str_repeat('x', 600_000);

        self::assertSame('a, b, c and d', $sandbox->render('{{ list|join(", ", " and ") }}', ['list' => new ArrayIterator(['a', 'b', 'c', 'd'])]));
        self::assertSame('1-2-3', $sandbox->render('{{ [1, 2, 3]|join("-") }}', []));
        self::assertSame('', $sandbox->render('{{ nothing|join }}', ['nothing' => null]));
        self::assertSame('', $sandbox->render('{{ []|join(", ", " and ") }}', []));
        self::assertSame('one', $sandbox->render('{{ ["one"]|join(", ", " and ") }}', []));
        self::assertSame('a and b', $sandbox->render('{{ {x: "a", y: "b"}|join(", ", " and ") }}', []));
        self::assertSame('7', $sandbox->render('{{ 7|join(",") }}', []));
        self::assertSame('1', $sandbox->render('{{ 1|replace({}) }}', []));
        self::assertSame('hello world', $sandbox->render('{{ "hello there"|replace({"there": "world", "": "never"}) }}', []));
        self::assertSame('b b', $sandbox->render('{{ "a a"|replace(map) }}', ['map' => new ArrayIterator(['a' => 'b'])]));
        self::assertSame('&lt;b&gt;', $sandbox->render('{{ html|e }}', ['html' => '<b>']));
        self::assertSame(1_048_576, \strlen($sandbox->render('{{ half ~ rest }}', ['half' => $half, 'rest' => str_repeat('y', 448_576)])));
        self::assertSame(1_048_576, \strlen($sandbox->render('{{ "x"|replace({"x": full}) }}', ['full' => str_repeat('x', 1_048_576)])));
        self::assertSame('0:a1:b', $sandbox->render('{% for key, value in items %}{{ key }}:{{ value }}{% endfor %}', ['items' => $this->letters()]));
        self::assertSame('last', $sandbox->render('{% for i in list %}{% if loop.last %}last{% endif %}{% endfor %}', ['list' => array_fill(0, 10_000, 1)]));

        for ($i = 0; $i < 20; ++$i) {
            self::assertSame(600_000, \strlen($sandbox->render('{{ half }}', ['half' => $half])), 'Each render opens its own budget.');
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('numbers')]
    public function testNumberFormatWritesWhatTwigWrites(string $expected, string $source, array $context = []): void
    {
        self::assertSame($expected, new SandboxedTemplates()->render($source, $context));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function numbers(): iterable
    {
        yield 'the defaults of Twig' => ['1,235', '{{ 1234.6|number_format }}'];
        yield 'nothing' => ['0', '{{ nothing|number_format }}', ['nothing' => null]];
        yield 'named arguments' => ['1 234,60', '{{ 1234.6|number_format(decimal: 2, decimalPoint: ",", thousandSep: " ") }}'];
        yield 'null arguments' => ['1,235', '{{ 1234.6|number_format(null, null, null) }}'];
        yield 'negative decimals' => ['1,200', '{{ 1234|number_format(-2) }}'];
        yield 'the lowest decimals' => ['0', '{{ 1234|number_format(-1e300) }}'];
        yield 'decimals as text' => ['1.50', '{{ "1.5"|number_format("2") }}'];
        yield 'decimals that are not a number' => ['1', '{{ 1|number_format("two") }}'];
        yield 'a negative number' => ['-1.234.567', '{{ (-1234567)|number_format(0, ",", ".") }}'];
        yield 'as many decimals as allowed' => ['1.'.str_repeat('0', 100), '{{ 1|number_format(100) }}'];
    }

    /**
     * PHP deprecates a float with a fraction where it wants an integer.
     */
    public function testDecimalsThatAreNotWholeAreCutWithoutADeprecation(): void
    {
        set_error_handler(static fn (int $level, string $message): never => throw new ErrorException($message));

        try {
            self::assertSame('1.0', new SandboxedTemplates()->render('{{ 1|number_format("1.5") }}', []));
        } finally {
            restore_error_handler();
        }
    }

    public function testASeparatorCountsAsOftenAsItIsWritten(): void
    {
        $sandbox = new SandboxedTemplates(new RenderBudget(maxValueBytes: 100));

        self::assertSame('999'.str_repeat('s', 60).'999', $sandbox->render('{{ 999999|number_format(0, "", long) }}', ['long' => str_repeat('s', 60)]));
        self::assertSame('1'.str_repeat('s', 40).'234'.str_repeat('s', 40).'567', $sandbox->render('{{ 1234567|number_format(0, "", long) }}', ['long' => str_repeat('s', 40)]));

        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('A value of a template holds at most 100 bytes.');
        $sandbox->render('{{ 1234567|number_format(0, "", long) }}', ['long' => str_repeat('s', 51)]);
    }

    /**
     * Refused before it is written, whatever is counted afterwards.
     */
    #[TestWith([1_234_567.0, '', 51])]
    #[TestWith([1_234.0, 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd', 41])]
    public function testALongNumberIsRefusedBeforeItIsWritten(float $number, string $point, int $separator): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIsOrContains('A value of a template holds at most 100 bytes.');
        new RenderBudget(maxValueBytes: 100)->formatNumber(new Environment(new ArrayLoader()), $number, 0, $point, str_repeat('s', $separator));
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('unwritable')]
    public function testReplaceAndJoinRefuseWhatTwigCannotWrite(string $source, array $context, string $message): void
    {
        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('The template cannot be rendered: '.$message);

        new SandboxedTemplates()->render($source, $context);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function unwritable(): iterable
    {
        yield 'a replacement that is not a mapping' => ['{{ "a"|replace("b") }}', [], 'The "replace" filter expects a sequence or a mapping, got "string".'];
        yield 'a replacement by a list' => ['{{ "a"|replace(map) }}', ['map' => ['a' => ['b']]], 'A value of type "array" cannot be written as text.'];
        yield 'the range operator' => ['{% for i in 1..3 %}{% endfor %}', [], 'A template of the newsletter cannot use the range operator ".."'];
        yield 'a list of lists joined' => ['{{ [[1]]|join }}', [], 'A value of type "array" cannot be written as text.'];
    }

    public function testTheBudgetNeverCastsAnObjectAndCountsOnlyWhatALoopWalks(): void
    {
        $budget = new RenderBudget();
        $object = new class {
            public function __toString(): string
            {
                return str_repeat('x', 2_000_000);
            }
        };
        $iterator = new ArrayIterator([1, 2]);

        self::assertSame($object, $budget->charge($object));
        self::assertSame(42, $budget->charge(42));
        self::assertSame('text', $budget->iterate('text'));
        self::assertSame($iterator, $budget->iterate($iterator));
        self::assertSame(RenderBudget::MAX_VALUE_BYTES, \strlen($budget->join([str_repeat('x', RenderBudget::MAX_VALUE_BYTES - 6), 'a', 'b'], ', ')));
        self::assertSame(10, new RenderBudgetVisitor()->getPriority());
    }

    public function testReplaceAndJoinMeasureTheirResultBeforeBuildingIt(): void
    {
        $budget = new RenderBudget();
        $full = str_repeat('x', RenderBudget::MAX_VALUE_BYTES);

        self::assertSame(RenderBudget::MAX_VALUE_BYTES / 2, \strlen($budget->replace($full, ['xx' => 'y', 'x' => 'x'])), 'A replacement that shrinks the text is not counted.');
        self::assertSame(RenderBudget::MAX_VALUE_BYTES, \strlen($budget->join([$full], '-', ' and ')));
        self::assertSame('ab', $budget->join($this->sameKeys()));
        self::assertSame('', $budget->join(new ArrayIterator([])));

        foreach ([
            'every growth' => static fn (): string => $budget->replace(str_repeat('x', 600_000), ['x' => 'xx']),
            'the text and its growth' => static fn (): string => $budget->replace(str_repeat('x', 600_000).'y', ['y' => str_repeat('z', 500_000)]),
            'each growth, never offset by a shrink' => static fn (): string => $budget->replace(str_repeat('ab', 400_000), ['a' => '', 'b' => 'bb']),
            'a traversable list' => static fn (): string => $budget->join(new ArrayIterator([str_repeat('x', 600_000), str_repeat('x', 600_000)])),
        ] as $case => $build) {
            try {
                $build();
                self::fail($case);
            } catch (RuntimeError $runtimeError) {
                self::assertSame('A value of a template holds at most 1048576 bytes.', $runtimeError->getRawMessage(), $case);
            }
        }
    }

    public function testEachRenderSpendsAtMostItsBudgetToTheByte(): void
    {
        $budget = new RenderBudget();
        $megabyte = str_repeat('x', RenderBudget::MAX_VALUE_BYTES);
        $budget->charge($megabyte);
        $budget->start();

        for ($i = 0; $i < 16; ++$i) {
            $budget->charge($megabyte);
        }

        self::assertSame($this, $budget->charge($this), 'An object costs nothing.');
        $this->expectExceptionMessageIsOrContains('A template produces at most 16777216 bytes in all.');
        $budget->charge('x');
    }

    public function testALoopReadsAtMostTheItemsLeftInTheBudget(): void
    {
        $budget = new RenderBudget();
        $budget->iterate(array_fill(0, 9_998, 1));

        $pulled = new ArrayObject();
        $items = (static function () use ($pulled): Generator {
            for ($i = 0; $i < 100; ++$i) {
                $pulled->append($i);

                yield $i;
            }
        })();

        try {
            $budget->iterate($items);
            self::fail('The loop walks past the budget.');
        } catch (RuntimeError) {
            // Three items read, one past the budget, and the generator advanced once more by `LimitIterator`.
            self::assertCount(4, $pulled);
        }
    }

    public function testTheLoopsOfARenderAreCountedTogether(): void
    {
        $budget = new RenderBudget();
        $budget->iterate(array_fill(0, 9_999, 1));
        $budget->iterate(new Markup(str_repeat('x', 50), 'UTF-8'));
        $budget->iterate('text');
        self::assertSame([1], $budget->iterate([1]));

        $budget->start();
        self::assertSame([0, 1], $budget->iterate(self::limited(2)));
        $walked = $budget->iterate(self::limited(9_998));
        self::assertIsArray($walked);
        self::assertCount(9_998, $walked);

        $this->expectExceptionMessageIsOrContains('The loops of a template walk at most 10000 items.');
        $budget->iterate([1]);
    }

    public function testEachBudgetIsSetWhenTheBudgetIsBuilt(): void
    {
        $budget = new RenderBudget(maxValueBytes: 4, maxSpentBytes: 6, maxIterations: 3);
        self::assertSame('abcd', $budget->charge('abcd'));
        self::assertSame('ab', $budget->charge('ab'));

        try {
            $budget->charge('a');
            self::fail('The render spends past its total.');
        } catch (RuntimeError $runtimeError) {
            self::assertSame('A template produces at most 6 bytes in all.', $runtimeError->getRawMessage());
        }

        $budget->start();

        try {
            $budget->charge('abcde');
            self::fail('A value holds more than its budget.');
        } catch (RuntimeError $runtimeError) {
            self::assertSame('A value of a template holds at most 4 bytes.', $runtimeError->getRawMessage());
        }

        self::assertSame([0, 1], $budget->iterate(self::limited(2)));
        self::assertSame([0], $budget->iterate(self::limited(1)));
        $this->expectExceptionMessageIsOrContains('The loops of a template walk at most 3 items.');
        $budget->iterate(self::limited(1));
    }

    public function testALoopOfATraversableReadsOnePastTheBudgetSet(): void
    {
        $budget = new RenderBudget(maxIterations: 3);
        $pulled = new ArrayObject();
        $items = (static function () use ($pulled): Generator {
            for ($i = 0; $i < 100; ++$i) {
                $pulled->append($i);

                yield $i;
            }
        })();

        try {
            $budget->iterate($items);
            self::fail('The loop walks past the budget.');
        } catch (RuntimeError) {
            self::assertCount(5, $pulled);
        }
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function budgetsBelowOne(): iterable
    {
        yield 'value' => [0, 1, 1];
        yield 'total' => [1, 0, 1];
        yield 'loops' => [1, 1, 0];
    }

    #[DataProvider('budgetsBelowOne')]
    public function testABudgetBelowOneIsRefused(int $value, int $total, int $loops): void
    {
        self::assertSame('x', new RenderBudget(1, 1, 1)->charge('x'));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Each budget of a render is one at least.');
        new RenderBudget($value, $total, $loops);
    }

    public function testTheSandboxRendersWithTheBudgetItIsGiven(): void
    {
        $templates = new SandboxedTemplates(new RenderBudget(maxIterations: 3));
        self::assertSame('123', $templates->render('{% for item in items %}{{ item }}{% endfor %}', ['items' => [1, 2, 3]]));
        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIs('The template cannot be rendered: The loops of a template walk at most 3 items.');
        $templates->render('{% for item in items %}{{ item }}{% endfor %}', ['items' => [1, 2, 3, 4]]);
    }

    /**
     * @return Generator<int, int>
     */
    private static function limited(int $count): Generator
    {
        for ($i = 0; $i < $count; ++$i) {
            yield $i;
        }
    }

    /**
     * @return Generator<int, string>
     */
    private function sameKeys(): Generator
    {
        yield 0 => 'a';
        yield 0 => 'b';
    }

    /**
     * @return Generator<int, string>
     */
    private function letters(): Generator
    {
        yield 'a';
        yield 'b';
    }
}
