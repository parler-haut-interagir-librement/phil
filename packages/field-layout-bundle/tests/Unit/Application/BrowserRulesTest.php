<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Application;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayoutBundle\Application\BrowserRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BrowserRules::class)]
final class BrowserRulesTest extends TestCase
{
    private const array CONTEXT = ['is_staff' => true, 'role' => 'editor', 'empty' => '', 'none' => null, 'tags' => ['a', 'b']];

    public function testTheStepsInReadingOrderEditabilityBeforeVisibility(): void
    {
        $layout = new ArrayLayoutReader()->read([
            'context' => ['is_staff'],
            'tabs' => [
                ['name' => 'one', 'label' => 'One', 'fields' => [
                    ['field' => 'title'],
                    ['field' => 'price', 'visible_when' => ['!!' => [['var' => 'title']]], 'editable_when' => ['var' => 'is_staff']],
                ]],
                ['name' => 'two', 'label' => 'Two', 'fields' => [
                    ['field' => 'notes', 'visible_when' => ['==' => [['var' => 'is_staff'], false]]],
                ]],
            ],
        ]);

        self::assertSame([
            ['compute' => '@editable:price', 'type' => 'boolean', 'value' => ['!!' => [false]]],
            ['field' => 'price', 'when' => ['!!' => [['var' => 'title']]]],
            ['field' => 'notes', 'when' => ['==' => [false, false]]],
        ], new BrowserRules()->steps($layout, ['is_staff' => false]));
    }

    public function testALayoutWithoutConditionsHasNoStep(): void
    {
        $layout = new ArrayLayoutReader()->read(['tabs' => [['name' => 'one', 'label' => 'One', 'fields' => [['field' => 'title']]]]]);

        self::assertSame([], new BrowserRules()->steps($layout, []));
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function rules(): iterable
    {
        yield 'a value' => [3, 3];
        yield 'a field' => [['var' => 'title'], ['var' => 'title']];
        yield 'a context variable' => [['var' => 'is_staff'], true];
        yield 'a context variable in a list' => [['var' => ['role']], 'editor'];
        yield 'a path into a context list' => [['var' => 'tags.1'], 'b'];
        yield 'a path out of a context value' => [['var' => 'role.name'], null];
        yield 'a missing path segment' => [['var' => 'tags.5'], null];
        yield 'a null context value and its default' => [['var' => ['none', ['var' => 'role']]], 'editor'];
        yield 'a null context value without default' => [['var' => ['none']], null];
        yield 'an empty context value keeps its value' => [['var' => ['empty', 'default']], ''];
        yield 'a field with a default read from the context' => [['var' => ['title', ['var' => 'role']]], ['var' => ['title', 'editor']]];
        yield 'a map as the arguments of a variable' => [['var' => ['x' => 'role']], 'editor'];
        yield 'a map with a default' => [['var' => ['x' => 'none', 'y' => ['var' => 'role']]], 'editor'];
        yield 'a number variable' => [['var' => 1], ['var' => 1]];
        yield 'an operator over both' => [['and' => [['var' => 'is_staff'], ['var' => 'title']]], ['and' => [true, ['var' => 'title']]]];
        yield 'an operator with one argument' => [['!' => ['var' => 'is_staff']], ['!' => true]];
        yield 'a map of two keys is a list of values' => [['a' => ['var' => 'role'], 'b' => 1], ['a' => 'editor', 'b' => 1]];
        yield 'missing drops the context variables with a value' => [['missing' => ['title', 'role', 'empty', 'none', 'unknown']], ['missing' => ['title', 'empty', 'none', 'unknown']]];
        yield 'missing of one name' => [['missing' => 'role'], ['missing' => []]];
        yield 'missing of one field' => [['missing' => 'title'], ['missing' => ['title']]];
        yield 'missing of a rule' => [['missing' => ['merge' => [['var' => 'role']]]], ['missing' => ['merge' => ['editor']]]];
        yield 'missing with a rule among the names' => [['missing' => ['title', ['var' => 'role']]], ['missing' => ['title', 'editor']]];
        yield 'missing of a path' => [['missing' => ['tags.0', 'tags.9']], ['missing' => ['tags.9']]];
        yield 'missing_some needs as many fewer' => [['missing_some' => [2, ['title', 'role', 'is_staff', 'body']]], ['missing_some' => [0, ['title', 'body']]]];
        yield 'missing_some never needs less than none' => [['missing_some' => [1, ['title', 'role', 'is_staff', 'body']]], ['missing_some' => [0, ['title', 'body']]]];
        yield 'missing_some keeps what is left to find' => [['missing_some' => [3, ['title', 'role', 'body']]], ['missing_some' => [2, ['title', 'body']]]];
        yield 'missing_some out of shape' => [['missing_some' => [['var' => 'role'], ['title']]], ['missing_some' => ['editor', ['title']]]];
        yield 'missing_some of three arguments' => [['missing_some' => [1, ['title'], 2]], ['missing_some' => [1, ['title'], 2]]];
        yield 'missing_some of one argument' => [['missing_some' => [1]], ['missing_some' => [1]]];
        yield 'missing_some with names that are no list' => [['missing_some' => [1, 'title']], ['missing_some' => [1, 'title']]];
    }

    #[DataProvider('rules')]
    public function testTheContextIsWrittenIn(mixed $rule, mixed $bound): void
    {
        self::assertSame($bound, new BrowserRules()->bind($rule, self::CONTEXT));
    }
}
