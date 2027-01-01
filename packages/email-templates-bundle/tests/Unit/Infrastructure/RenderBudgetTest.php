<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Infrastructure;

use ArrayIterator;
use ArrayObject;
use ErrorException;
use Generator;
use Phil\EmailTemplatesBundle\Application\Rendering\RenderContext;
use Phil\EmailTemplatesBundle\Application\Rendering\Theme;
use Phil\EmailTemplatesBundle\Domain\Exception\RenderingFailed;
use Phil\EmailTemplatesBundle\Domain\Schema\VariableSchema;
use Phil\EmailTemplatesBundle\Domain\Status\BodyFormat;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Locale;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateDefinition;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateKey;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\BudgetedExpression;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\RenderBudget;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\RenderBudgetVisitor;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\SandboxedEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Markup;

/**
 * A source of a template spends its budget while it renders, before its output is measured.
 */
#[CoversClass(RenderBudget::class)]
#[CoversClass(RenderBudgetVisitor::class)]
#[CoversClass(BudgetedExpression::class)]
#[CoversClass(SandboxedEngine::class)]
final class RenderBudgetTest extends TestCase
{
    private const string VALUE = 'A value of a template holds at most 1048576 bytes.';

    private const string SPENT = 'A template produces at most 16777216 bytes in all.';

    private const string PADDING = 'The "format" filter pads to at most 1000 characters, written in the format.';

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('overspending')]
    public function testATemplateThatWouldExhaustTheWorkerIsRefusedWhileItRenders(string $body, array $values, string $message): void
    {
        $this->expectException(RenderingFailed::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->body($body, $values);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function overspending(): iterable
    {
        $half = str_repeat('x', 600_000);
        $thirty = array_fill(0, 30, 1);
        $decimals = 'The "number_format" filter writes at most 100 decimals.';

        yield 'a string doubled, never written' => ['{% set a = "xxxxxxxxxxxxxxxx" %}'.str_repeat('{% set a = a ~ a %}', 17), [], self::VALUE];
        yield 'a string doubled by a filter' => ['{% set a = half|replace({"x": "xx"}) %}', ['half' => $half], self::VALUE];
        yield 'a replacement multiplied' => ['{% set a = "xxxxxxxxxx"|replace({"x": half}) %}', ['half' => $half], self::VALUE];
        yield 'a list joined by a long glue' => ['{% set a = ["a", "b", "c"]|join(half) %}', ['half' => $half], self::VALUE];
        yield 'too many decimals' => ['{% set a = 1|number_format(2000000000) %}', [], $decimals];
        yield 'one decimal too many' => ['{% set a = 1|number_format(101) %}', [], $decimals];
        yield 'a number with a long separator' => ['{% set a = 1234567|number_format(0, ".", half) %}', ['half' => $half], self::VALUE];
        yield 'a wide padding' => ['{% set a = "%2000000000s"|format("x") %}', [], self::PADDING];
        yield 'a padding one too wide' => ["{% set a = \"%1\$'x-1001s\"|format('x') %}", [], self::PADDING];
        yield 'a wide precision' => ['{% set a = "%.1001f"|format(1) %}', [], self::PADDING];
        yield 'a padding past the integers' => ['{% set a = "%99999999999999999999s"|format(1) %}', [], self::PADDING];
        yield 'a padding taken from a value' => ['{% set a = "%*d"|format(2000000000, 1) %}', [], self::PADDING];
        yield 'a precision taken from a value' => ['{% set a = "%.*f"|format(2000, 1) %}', [], self::PADDING];
        yield 'a value written twice by a format' => ['{% set a = "%1$s%1$s"|format(half) %}', ['half' => $half], self::VALUE];
        yield 'a text split into letters' => ['{% set a = half|split("") %}', ['half' => $half], self::VALUE];
        yield 'many values, each short' => ['{% for i in thirty %}{% set a = half ~ "" %}{% endfor %}', ['half' => $half, 'thirty' => $thirty], self::SPENT];
        yield 'a block captured, never written' => ['{% set a %}{% for i in thirty %}{{ half }}{% endfor %}{% endset %}', ['half' => $half, 'thirty' => $thirty], self::SPENT];
        yield 'text of the template in a loop' => ['{% for i in many %}'.str_repeat('t', 65_536).'{% endfor %}', ['many' => array_fill(0, 300, 1)], self::SPENT];
        yield 'a literal written in a loop' => ['{% for i in many %}{{ "'.str_repeat('t', 65_536).'" }}{% endfor %}', ['many' => array_fill(0, 300, 1)], self::SPENT];
        yield 'loops nested' => ['{% for a in list %}{% for b in list %}{% endfor %}{% endfor %}', ['list' => array_fill(0, 317, 1)], 'The loops of a template walk at most 100000 items.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('asBefore')]
    public function testTheBoundedFiltersWriteWhatTwigWrites(string $expected, string $body, array $values = []): void
    {
        self::assertSame($expected, $this->body($body, $values));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function asBefore(): iterable
    {
        yield 'a list joined' => ['a, b and c', '{{ ["a", "b", "c"]|join(", ", " and ") }}'];
        yield 'one item joined' => ['one', '{{ ["one"]|join(", ", " and ") }}'];
        yield 'nothing joined' => ['', '{{ []|join(", ", " and ") }}'];
        yield 'a mapping joined' => ['a-b', '{{ {x: "a", y: "b"}|join("-") }}'];
        yield 'a number joined' => ['7', '{{ 7|join(",") }}'];
        yield 'a text replaced' => ['hello world', '{{ "hello there"|replace({"there": "world", "": "never"}) }}'];
        yield 'the defaults of number_format' => ['1,235', '{{ 1234.6|number_format }}'];
        yield 'named arguments' => ['1 234,60', '{{ 1234.6|number_format(decimal: 2, decimalPoint: ",", thousandSep: " ") }}'];
        yield 'negative decimals' => ['1,200', '{{ 1234|number_format(-2) }}'];
        yield 'the lowest decimals' => ['0', '{{ 1234|number_format(-1e300) }}'];
        yield 'decimals that are not a number' => ['1', '{{ 1|number_format("two") }}'];
        yield 'as many decimals as allowed' => ['1.'.str_repeat('0', 100), '{{ 1|number_format(100) }}'];
        yield 'a format' => ['007 of 1.50, 100%', '{{ "%03d of %.2f, %d%%"|format(7, 1.5, 100) }}'];
        yield 'a percent sign before a number' => ['100% 5000 x', '{{ "100%% 5000 %s"|format("x") }}'];
        yield 'the widest padding' => [str_repeat('.', 999).'x', "{{ \"%'.1000s\"|format('x') }}"];
        yield 'a format without a conversion' => ['plain', '{{ "plain"|format }}'];
        yield 'nothing in a format' => ['[]', '{{ "[%s]"|format(nothing) }}', ['nothing' => null]];
        yield 'a text split' => ['a b', '{{ "a,b"|split(",")|join(" ") }}'];
        yield 'nested loops within the budget' => ['', '{% for a in list %}{% for b in list %}{% endfor %}{% endfor %}', ['list' => array_fill(0, 315, 1)]];
    }

    public function testEachSourceOpensItsOwnBudget(): void
    {
        $engine = new SandboxedEngine(Theme::create());
        $half = str_repeat('x', 500_000);

        for ($i = 0; $i < 40; ++$i) {
            self::assertSame(500_000, \strlen($this->body('{{ half }}', ['half' => $half], $engine)));
        }
    }

    public function testALargerBodyOpensALargerBudget(): void
    {
        $engine = new SandboxedEngine(Theme::create(), maxBytes: 5_242_880);
        $mebibyte = str_repeat('x', 1_048_576);

        self::assertSame(5_242_880, \strlen($this->body('{{ a ~ a ~ a ~ a ~ a }}', ['a' => $mebibyte], new SandboxedEngine(Theme::create(), maxBytes: 10_485_760))));
        self::assertSame(5_242_880, \strlen($this->body('{% for i in five %}{{ a }}{% endfor %}', ['a' => $mebibyte, 'five' => [1, 2, 3, 4, 5]], $engine)));

        $this->expectExceptionMessageIsOrContains('A template produces at most 20971520 bytes in all.');
        $this->body('{% for i in many %}{% set b = a ~ "" %}{% endfor %}', ['a' => $mebibyte, 'many' => array_fill(0, 21, 1)], $engine);
    }

    public function testTheBudgetIsSpentToTheByte(): void
    {
        $budget = new RenderBudget(100, 250);
        $budget->charge(str_repeat('x', 100));
        $budget->charge(new Markup(str_repeat('x', 100), 'UTF-8'));
        self::assertSame([1, 2, 3], $budget->charge([1, 2, 3]));
        self::assertSame(42, $budget->charge(42));
        self::assertSame($budget, $budget->charge($budget), 'An object costs nothing.');

        try {
            $budget->charge('x');
            self::fail('The render spends past its total.');
        } catch (RuntimeError $runtimeError) {
            self::assertSame('A template produces at most 250 bytes in all.', $runtimeError->getRawMessage());
        }

        $budget->start();
        $budget->charge(str_repeat('x', 100));
        $budget->charge(str_repeat('x', 100));
        $budget->charge(str_repeat('x', 50));

        try {
            $budget->charge('x');
            self::fail('The next render spends past its total.');
        } catch (RuntimeError) {
            $budget->start();
        }

        $this->expectExceptionMessageIs('A value of a template holds at most 100 bytes.');
        $budget->charge([1, 2, 3, 4, 5, 6, 7]);
    }

    /**
     * Refused before it is built, whatever is counted afterwards.
     *
     * @param callable(RenderBudget): string $write
     */
    #[DataProvider('measured')]
    public function testAFilterMeasuresItsResultBeforeBuildingIt(int $length, callable $write): void
    {
        self::assertSame($length, \strlen($write(new RenderBudget($length))));

        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIs('A value of a template holds at most '.($length - 1).' bytes.');
        $write(new RenderBudget($length - 1));
    }

    /**
     * @return iterable<string, array{int, callable(RenderBudget): string}>
     */
    public static function measured(): iterable
    {
        $twig = new Environment(new ArrayLoader());

        yield 'replace' => [26, static fn (RenderBudget $budget): string => $budget->replace('xx-xx', ['x' => 'aaa', '-' => 'bbbbbbbbbbbbbb'])];
        yield 'replace, a growth never offset by a shrink' => [8, static fn (RenderBudget $budget): string => $budget->replace('aabb', new ArrayIterator(['zz' => '', 'b' => 'xxx']))];
        yield 'join' => [7, static fn (RenderBudget $budget): string => $budget->join(['a', 'b', 'c'], '--')];
        yield 'join with a longer last glue' => [7, static fn (RenderBudget $budget): string => $budget->join(new ArrayIterator(['aa', 'b']), '-', ' or ')];
        yield 'number_format' => [13, static fn (RenderBudget $budget): string => $budget->formatNumber($twig, 1234567, 0, '', 'sss')];
        yield 'number_format, rounded to the hundred' => [4, static fn (RenderBudget $budget): string => $budget->formatNumber($twig, 1234, -2, '', '')];
        yield 'number_format of two digits' => [2, static fn (RenderBudget $budget): string => $budget->formatNumber($twig, 95, 0, '', 's')];
        yield 'number_format of six digits' => [7, static fn (RenderBudget $budget): string => $budget->formatNumber($twig, 123456, 0, '', 's')];
        yield 'join of values under the same key' => [3, static fn (RenderBudget $budget): string => $budget->join((static function (): Generator {
            yield 'x' => 'a';
            yield 'x' => 'b';
        })(), '-')];
        yield 'number_format with decimals' => [16, static fn (RenderBudget $budget): string => $budget->formatNumber($twig, 1234567, 2, 'd', 'sss')];
    }

    public function testAReplacementThatShrinksTheTextGivesNothingBack(): void
    {
        self::assertSame('xxxxxx', new RenderBudget(8)->replace('aabb', ['a' => '', 'b' => 'xxx']));

        $this->expectExceptionMessageIs('A value of a template holds at most 7 bytes.');
        new RenderBudget(7)->replace('aabb', ['a' => '', 'b' => 'xxx']);
    }

    public function testAFormatTakesItsValuesInTheirOrderWhateverTheirNames(): void
    {
        self::assertSame('a-b', new RenderBudget()->format('%s-%s', first: 'a', second: 'b'));
    }

    public function testAFormatCountsEachConversionWithItsPadding(): void
    {
        $long = str_repeat('x', 400);
        $budget = new RenderBudget(1 + 6 + 2 * 400 + 30);
        self::assertSame(1 + 400 + 400, \strlen($budget->format('-%30s%s', $long, $long)));
        self::assertSame(401, \strlen(new RenderBudget(3 + 400)->format('-%s', $long)));
        self::assertSame(1, \strlen(new RenderBudget(2 + 320)->format('%s', 1)));
        self::assertSame('1.00', new RenderBudget(4 + 320 + 2)->format('%.2f', 1));

        foreach ([
            static fn (): string => new RenderBudget(1 + 5 + 2 * 400 + 29)->format('-%30s%s', $long, $long),
            static fn (): string => new RenderBudget(1 + 320)->format('%s', 1),
            static fn (): string => new RenderBudget(4 + 320 + 1)->format('%.2f', 1),
        ] as $write) {
            try {
                $write();
                self::fail('The format is longer than a value.');
            } catch (RuntimeError $runtimeError) {
                self::assertStringStartsWith('A value of a template holds at most ', $runtimeError->getRawMessage());
            }
        }
    }

    public function testTheLoopsWalkAsManyItemsAsTheBudgetHoldsInEachRender(): void
    {
        $budget = new RenderBudget();
        $items = array_fill(0, RenderBudget::MAX_ITERATIONS, 1);

        $budget->iterate($items);
        $budget->start();
        self::assertSame($items, $budget->iterate($items));

        $this->expectExceptionMessageIs('The loops of a template walk at most 100000 items.');
        $budget->iterate([1]);
    }

    public function testALoopReadsAtMostTheItemsLeftInTheBudget(): void
    {
        $budget = new RenderBudget();
        $budget->iterate(new ArrayIterator(array_fill(0, 99_998, 1)));
        self::assertSame('text', $budget->iterate('text'));
        $pulled = new ArrayObject();

        try {
            $budget->iterate($this->items($pulled));
            self::fail('The loop walks past the budget.');
        } catch (RuntimeError) {
            // Three items read, one past the budget, and the generator advanced once more by `LimitIterator`.
            self::assertCount(4, $pulled);
        }

        $budget->start();
        self::assertSame(range(0, 99), $budget->iterate($this->items(new ArrayObject())));
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('unwritable')]
    public function testAFilterRefusesWhatTwigCannotWrite(string $body, array $values, string $message): void
    {
        $this->expectException(RenderingFailed::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->body($body, $values);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function unwritable(): iterable
    {
        yield 'a replacement that is not a mapping' => ['{{ "a"|replace("b") }}', [], 'The "replace" filter expects a sequence or a mapping, got "string".'];
        yield 'a replacement by a list' => ['{{ "a"|replace(map) }}', ['map' => ['a' => ['b']]], 'A value of type "array" cannot be written as text.'];
        yield 'a list of lists joined' => ['{{ [[1]]|join }}', [], 'A value of type "array" cannot be written as text.'];
        yield 'a list in a format' => ['{{ "%s"|format([1]) }}', [], 'A value of type "array" cannot be written as text.'];
    }

    /**
     * PHP deprecates a float with a fraction where it wants an integer.
     */
    public function testDecimalsThatAreNotWholeAreCutWithoutADeprecation(): void
    {
        set_error_handler(static fn (int $level, string $message): never => throw new ErrorException($message));

        try {
            self::assertSame('1.0', $this->body('{{ 1|number_format("1.5") }}'));
        } finally {
            restore_error_handler();
        }
    }

    public function testTheChecksWrapWhatTheEscaperAndTheSandboxLeft(): void
    {
        self::assertSame(10, new RenderBudgetVisitor()->getPriority());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function body(string $body, array $values = [], ?SandboxedEngine $engine = null): string
    {
        $definition = TemplateDefinition::create('Hi', $body, BodyFormat::Html, '', null, VariableSchema::fromArray([]), []);

        return ($engine ?? new SandboxedEngine(Theme::create()))->render($definition, $values, new RenderContext(TemplateKey::fromString('welcome'), Site::shared(), Locale::fromString('en'), []))->html;
    }

    /**
     * @param ArrayObject<int, int> $pulled
     *
     * @return Generator<int, int>
     */
    private function items(ArrayObject $pulled): Generator
    {
        for ($i = 0; $i < 100; ++$i) {
            $pulled->append($i);

            yield $i;
        }
    }
}
