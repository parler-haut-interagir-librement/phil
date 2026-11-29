<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayout\Names;
use Phil\FieldLayout\Placement;
use Phil\FieldLayout\Tab;
use Phil\FieldLayout\Width;
use Phil\FormLogic\Contract\Expression;
use Phil\FormLogic\JsonLogic\JsonLogicReader;
use Phil\FormLogic\Typing\Schema;
use Phil\FormLogic\Typing\VariableDefinition;
use Phil\FormLogic\Typing\VariableType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A layout: its tabs, its context, the order its conditions read in, its client rules, its definition and its types.
 */
#[CoversClass(FieldLayout::class)]
#[CoversClass(Names::class)]
final class FieldLayoutTest extends TestCase
{
    private function rule(mixed $rule): Expression
    {
        return new JsonLogicReader()->parse($rule);
    }

    public function testItKeepsItsTabsAndPlacementsInReadingOrder(): void
    {
        $title = new Placement('title');
        $price = new Placement('price', width: Width::Half, editableWhen: $this->rule(['var' => 'is_staff']));
        $guest = new Placement('guest', visibleWhen: $this->rule(['var' => 'title']));
        $layout = new FieldLayout([new Tab('general', 'General', [$title, $price]), new Tab('more', 'More', [$guest])], ['is_staff']);

        self::assertSame(['general', 'more'], array_map(static fn (Tab $tab): string => $tab->name, $layout->tabs));
        self::assertSame([0, 1], array_keys($layout->tabs));
        self::assertSame(['is_staff'], $layout->context);
        self::assertSame(['title' => $title, 'price' => $price, 'guest' => $guest], $layout->placements());
        self::assertSame($price, $layout->placement('price'));
        self::assertNull($layout->placement('is_staff'));
        self::assertSame([['field' => 'guest', 'when' => ['var' => 'title']]], $layout->visibility()->toArray());
        self::assertSame(['price' => ['var' => 'is_staff']], $layout->editability());
        self::assertSame([
            'context' => ['is_staff'],
            'tabs' => [
                ['name' => 'general', 'label' => 'General', 'fields' => [['field' => 'title'], ['field' => 'price', 'width' => 2, 'editable_when' => ['var' => 'is_staff']]]],
                ['name' => 'more', 'label' => 'More', 'fields' => [['field' => 'guest', 'visible_when' => ['var' => 'title']]]],
            ],
        ], $layout->toArray());
    }

    public function testWithoutContextItsDefinitionHasNone(): void
    {
        $layout = new FieldLayout([new Tab('t', 'T', [new Placement('a')])]);

        self::assertSame(['tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['field' => 'a']]]]], $layout->toArray());
        self::assertSame([], $layout->visibility()->steps);
        self::assertSame([], $layout->editability());
    }

    public function testItHasAtLeastOneTab(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('A layout has 1 to 50 tabs.'));

        new FieldLayout([]);
    }

    public function testItHasAtMostFiftyTabs(): void
    {
        $tabs = [];

        for ($i = 0; $i < 50; ++$i) {
            $tabs[] = new Tab('t'.$i, 'T', [new Placement('f'.$i)]);
        }

        self::assertCount(50, new FieldLayout($tabs)->tabs);

        $this->expectExceptionObject(InvalidLayout::because('A layout has 1 to 50 tabs.'));

        new FieldLayout([...$tabs, new Tab('t50', 'T', [new Placement('f50')])]);
    }

    public function testItPlacesAtMostFiveHundredFields(): void
    {
        $placements = [];

        for ($i = 0; $i < 500; ++$i) {
            $placements[] = new Placement('f'.$i);
        }

        self::assertCount(500, new FieldLayout([new Tab('t', 'T', $placements)])->placements());

        $this->expectExceptionObject(InvalidLayout::because('A layout places at most 500 fields.'));

        new FieldLayout([new Tab('t', 'T', [...$placements, new Placement('f500')])]);
    }

    public function testItReadsAtMostFiftyContextVariables(): void
    {
        $context = array_map(static fn (int $i): string => 'c'.$i, range(1, 50));
        $tab = new Tab('t', 'T', [new Placement('a')]);

        self::assertCount(50, new FieldLayout([$tab], $context)->context);

        $this->expectExceptionObject(InvalidLayout::because('A layout reads at most 50 context variables.'));

        new FieldLayout([$tab], [...$context, 'c51']);
    }

    public function testAContextVariableIsNamedByAName(): void
    {
        $this->expectException(InvalidLayout::class);
        $this->expectExceptionMessageIsOrContains('A context variable is named by');

        new FieldLayout([new Tab('t', 'T', [new Placement('a')])], ['a.b']);
    }

    public function testAContextVariableIsDeclaredOnce(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('The context variable "c" is declared twice.'));

        new FieldLayout([new Tab('t', 'T', [new Placement('a')])], ['c', 'c']);
    }

    public function testATabIsDeclaredOnce(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('The tab "t" is declared twice.'));

        new FieldLayout([new Tab('t', 'T', [new Placement('a')]), new Tab('t', 'T', [new Placement('b')])]);
    }

    public function testAHandleIsPlacedOnce(): void
    {
        try {
            new FieldLayout([new Tab('t', 'T', [new Placement('a')]), new Tab('u', 'U', [new Placement('a')])]);
            self::fail('The handle is placed twice.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertSame('"a" is placed twice, or is also a context variable: a field placed twice takes a handle of its own.', $invalidLayout->getMessage());
            self::assertSame('a', $invalidLayout->handle);
        }
    }

    public function testAFieldIsPlacedTwiceUnderTwoHandles(): void
    {
        $layout = new FieldLayout([new Tab('t', 'T', [new Placement('a'), new Placement('a', 'a_again')])]);

        self::assertSame(['a', 'a_again'], array_keys($layout->placements()));
    }

    public function testAHandleIsNotAContextVariable(): void
    {
        $this->expectExceptionMessageIsOrContains('"c" is placed twice, or is also a context variable');

        new FieldLayout([new Tab('t', 'T', [new Placement('c')])], ['c']);
    }

    public function testAConditionReadsOnlyEarlierHandlesAndTheContext(): void
    {
        $layout = new FieldLayout([
            new Tab('t', 'T', [new Placement('a'), new Placement('b', visibleWhen: $this->rule(['var' => 'a.x']))]),
            new Tab('u', 'U', [new Placement('c', editableWhen: $this->rule(['and' => [['var' => 'b'], ['var' => 'ctx']]]))]),
        ], ['ctx']);

        self::assertCount(3, $layout->placements());

        try {
            new FieldLayout([new Tab('t', 'T', [new Placement('b', visibleWhen: $this->rule(['var' => 'a'])), new Placement('a')])]);
            self::fail('A later handle is read.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertSame('A condition of "b" reads "a", which is neither placed before it nor a context variable.', $invalidLayout->getMessage());
            self::assertSame('b', $invalidLayout->handle);
        }
    }

    public function testAConditionDoesNotReadItsOwnHandle(): void
    {
        $this->expectExceptionMessageIsOrContains('A condition of "a" reads "a"');

        new FieldLayout([new Tab('t', 'T', [new Placement('a', editableWhen: $this->rule(['var' => 'a']))])]);
    }

    public function testTheConditionsAreCheckedAgainstTheTypes(): void
    {
        $layout = new FieldLayout([new Tab('t', 'T', [
            new Placement('level', editableWhen: $this->rule(['==' => [['var' => 'role'], 'staff']])),
            new Placement('note', visibleWhen: $this->rule(['in' => [['var' => 'level'], ['beginner', 'expert']]])),
        ])], ['role']);
        $schema = new Schema([
            new VariableDefinition('role', VariableType::Choice, ['staff', 'member']),
            new VariableDefinition('level', VariableType::Choice, ['beginner', 'expert']),
        ]);

        $layout->check($schema);

        try {
            $layout->check(new Schema([new VariableDefinition('role', VariableType::Choice, ['staff', 'member']), new VariableDefinition('level', VariableType::Choice, ['beginner'])]));
            self::fail('A choice it never takes is accepted.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertStringStartsWith('A condition of "note" does not fit the types: "level" is compared with "expert"', $invalidLayout->getMessage());
            self::assertSame('note', $invalidLayout->handle);
            self::assertNotNull($invalidLayout->getPrevious());
        }

        $this->expectExceptionMessageIsOrContains('A condition of "level" does not fit the types: "role" is compared with "staff"');

        $layout->check(new Schema([new VariableDefinition('role', VariableType::Choice, ['member']), new VariableDefinition('level', VariableType::Choice, ['beginner', 'expert'])]));
    }

    public function testItsEditabilityKeepsEveryRule(): void
    {
        $layout = new FieldLayout([new Tab('t', 'T', [
            new Placement('a', editableWhen: $this->rule(['var' => 'x'])),
            new Placement('b'),
            new Placement('c', editableWhen: $this->rule(['var' => 'y'])),
        ])], ['x', 'y']);

        self::assertSame(['a' => ['var' => 'x'], 'c' => ['var' => 'y']], $layout->editability());
    }
}
