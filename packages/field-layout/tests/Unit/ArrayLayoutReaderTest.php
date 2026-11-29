<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\Exception\InvalidLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A layout read from its definition as arrays, and every definition it refuses.
 */
#[CoversClass(ArrayLayoutReader::class)]
final class ArrayLayoutReaderTest extends TestCase
{
    public function testItReadsTabsPlacementsContextAndImports(): void
    {
        $definition = [
            'context' => ['is_staff'],
            'sets' => [
                'address' => [
                    ['field' => 'street'],
                    ['field' => 'city', 'width' => 2, 'visible_when' => ['var' => 'street']],
                ],
            ],
            'tabs' => [
                ['name' => 'general', 'label' => 'General', 'fields' => [
                    ['field' => 'title', 'handle' => 'name', 'width' => 3, 'label' => 'Title', 'instructions' => 'i', 'tip' => 't', 'warning' => 'w', 'editable_when' => ['var' => 'is_staff'], 'always_save' => true],
                    ['import' => 'address', 'prefix' => 'billing_'],
                ]],
                ['name' => 'shipping', 'label' => 'Shipping', 'fields' => [
                    ['import' => 'address', 'prefix' => 'shipping_'],
                    ['field' => 'note', 'always_save' => false, 'label' => null, 'width' => 4],
                    ['field' => 'other', 'always_save' => null],
                ]],
            ],
        ];

        self::assertSame([
            'context' => ['is_staff'],
            'tabs' => [
                ['name' => 'general', 'label' => 'General', 'fields' => [
                    ['field' => 'title', 'handle' => 'name', 'width' => 3, 'label' => 'Title', 'instructions' => 'i', 'tip' => 't', 'warning' => 'w', 'editable_when' => ['var' => 'is_staff'], 'always_save' => true],
                    ['field' => 'street', 'handle' => 'billing_street'],
                    ['field' => 'city', 'handle' => 'billing_city', 'width' => 2, 'visible_when' => ['var' => 'billing_street']],
                ]],
                ['name' => 'shipping', 'label' => 'Shipping', 'fields' => [
                    ['field' => 'street', 'handle' => 'shipping_street'],
                    ['field' => 'city', 'handle' => 'shipping_city', 'width' => 2, 'visible_when' => ['var' => 'shipping_street']],
                    ['field' => 'note'],
                    ['field' => 'other'],
                ]],
            ],
        ], new ArrayLayoutReader()->read($definition)->toArray());
    }

    public function testItReadsWhatItWrites(): void
    {
        $definition = ['tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['field' => 'a', 'visible_when' => null], ['field' => 'b', 'editable_when' => ['missing_some' => [1, ['a']]]]]]]];
        $reader = new ArrayLayoutReader();

        self::assertSame($definition, $reader->read($reader->read($definition)->toArray())->toArray());
    }

    public function testEmptyListsOfSetsAndContextAreRead(): void
    {
        self::assertSame([], new ArrayLayoutReader()->read(['context' => [], 'sets' => [], 'tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['field' => 'a']]]]])->context);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, non-empty-string}>
     */
    public static function refused(): iterable
    {
        $tab = static fn (array $fields): array => ['tabs' => [['name' => 't', 'label' => 'T', 'fields' => $fields]]];

        yield 'an unknown key' => [['tabs' => [], 'theme' => 'dark'], 'A layout takes the keys context, sets, tabs; "theme" is not one.'];
        yield 'an unknown numeric key' => [[0 => 'x'], 'A layout takes the keys context, sets, tabs; "0" is not one.'];
        yield 'no tabs' => [[], 'The tabs of a layout are a list.'];
        yield 'tabs by name' => [['tabs' => ['t' => []]], 'The tabs of a layout are a list.'];
        yield 'too many tabs' => [['tabs' => array_fill(0, 51, [])], 'The tabs of a layout are a list.'];
        yield 'an empty list of tabs' => [['tabs' => []], 'A layout has 1 to 50 tabs.'];
        yield 'a tab that is a text' => [['tabs' => ['t']], 'A tab is a name, a label and its fields.'];
        yield 'a tab as a list' => [['tabs' => [['t', 'T']]], 'A tab is a name, a label and its fields.'];
        yield 'an unknown tab key' => [['tabs' => [['name' => 't', 'icon' => 'x']]], 'A tab takes the keys name, label, fields; "icon" is not one.'];
        yield 'a tab without a name' => [['tabs' => [['label' => 'T', 'fields' => []]]], 'A tab is named by a text.'];
        yield 'a tab without a label' => [['tabs' => [['name' => 't', 'fields' => [['field' => 'a']]]]], 'The tab "t" has a label, as a text.'];
        yield 'a tab without fields' => [['tabs' => [['name' => 't', 'label' => 'T']]], 'The fields of the tab "t" are a list.'];
        yield 'a tab with too many fields' => [$tab(array_fill(0, 501, ['field' => 'a'])), 'The fields of the tab "t" are a list.'];
        yield 'a field that is a text' => [$tab(['a']), 'A field of the tab "t" is a placement or an import.'];
        yield 'a placement without a field' => [$tab([['label' => 'A']]), 'A placement names its field by a text.'];
        yield 'an unknown placement key' => [$tab([['field' => 'a', 'hidden' => true]]), 'A placement takes the keys field, handle, width, label, instructions, tip, warning, visible_when, editable_when, always_save; "hidden" is not one.'];
        yield 'a width that is a text' => [$tab([['field' => 'a', 'width' => '2']]), 'The width of "a" is 1 to 4 quarters.'];
        yield 'a width of zero' => [$tab([['field' => 'a', 'width' => 0]]), 'The width of "a" is 1 to 4 quarters.'];
        yield 'a width of five' => [$tab([['field' => 'a', 'width' => 5]]), 'The width of "a" is 1 to 4 quarters.'];
        yield 'a label that is a number' => [$tab([['field' => 'a', 'label' => 3]]), 'The label of "a" is a text.'];
        yield 'a handle that is a number' => [$tab([['field' => 'a', 'handle' => 3]]), 'The handle of "a" is a text.'];
        yield 'instructions that are a list' => [$tab([['field' => 'a', 'instructions' => []]]), 'The instructions of "a" is a text.'];
        yield 'a tip that is true' => [$tab([['field' => 'a', 'tip' => true]]), 'The tip of "a" is a text.'];
        yield 'a warning that is a number' => [$tab([['field' => 'a', 'warning' => 1]]), 'The warning of "a" is a text.'];
        yield 'always_save as a text' => [$tab([['field' => 'a', 'always_save' => 'yes']]), 'The always_save of "a" is true or false.'];
        yield 'an unknown operator' => [$tab([['field' => 'a', 'visible_when' => ['regex' => ['x']]]]), 'The visible_when of "a" is not a rule: An object of a rule is one operation of the subset'];
        yield 'an unknown operator when editable' => [$tab([['field' => 'a', 'editable_when' => ['regex' => ['x']]]]), 'The editable_when of "a" is not a rule:'];
        yield 'sets as a list' => [['sets' => [[['field' => 'a']]], 'tabs' => []], 'The sets of a layout are field sets by name.'];
        yield 'a set that is not a list' => [['sets' => ['s' => ['field' => 'a']], 'tabs' => []], 'The field set "s" is a list of placements.'];
        yield 'a set placement that is a text' => [['sets' => ['s' => ['a']], 'tabs' => []], 'A placement is a field and its settings.'];
        yield 'an unknown import' => [$tab([['import' => 'address', 'prefix' => 'b_']]), 'The field set "address" is imported, which the layout does not declare.'];
        yield 'an import named by a number' => [$tab([['import' => 1, 'prefix' => 'b_']]), 'An import names its field set by a text.'];
        yield 'an import without a prefix' => [['sets' => ['s' => [['field' => 'a']]]] + $tab([['import' => 's']]), 'The import of "s" has a prefix, as a text.'];
        yield 'an import with an unknown key' => [$tab([['import' => 's', 'prefix' => 'b_', 'label' => 'x']]), 'An import takes the keys import, prefix; "label" is not one.'];
        yield 'a context that is a text' => [['context' => 'is_staff'] + $tab([['field' => 'a']]), 'The context of a layout is a list of names.'];
        yield 'a context that is too long' => [['context' => array_fill(0, 51, 'c')] + $tab([['field' => 'a']]), 'The context of a layout is a list of names.'];
        yield 'a context variable that is a number' => [['context' => [1]] + $tab([['field' => 'a']]), 'A context variable is named by a text.'];
    }

    /**
     * @param array<array-key, mixed> $definition
     * @param non-empty-string        $message
     */
    #[DataProvider('refused')]
    public function testItRefuses(array $definition, string $message): void
    {
        try {
            new ArrayLayoutReader()->read($definition);
            self::fail('The definition is read.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertStringStartsWith($message, $invalidLayout->getMessage());
        }
    }

    public function testARuleItRefusesNamesItsPlacement(): void
    {
        try {
            new ArrayLayoutReader()->read(['tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['field' => 'a', 'visible_when' => ['regex' => 1]]]]]]);
            self::fail('The rule is read.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertSame('a', $invalidLayout->handle);
            self::assertNotNull($invalidLayout->getPrevious());
        }
    }

    public function testItReadsAsManyTabsContextVariablesAndFieldsAsALayoutHolds(): void
    {
        $tabs = array_map(static fn (int $i): array => ['name' => 't'.$i, 'label' => 'T', 'fields' => [['field' => 'f'.$i]]], range(1, 49));
        $tabs[] = ['name' => 'last', 'label' => 'Last', 'fields' => array_map(static fn (int $i): array => ['field' => 'g'.$i], range(1, 451))];
        $layout = new ArrayLayoutReader()->read(['context' => array_map(static fn (int $i): string => 'c'.$i, range(1, 50)), 'tabs' => $tabs]);

        self::assertCount(50, $layout->tabs);
        self::assertCount(50, $layout->context);
        self::assertCount(500, $layout->placements());
    }

    public function testATabListsAtMostFiveHundredFields(): void
    {
        $fields = array_map(static fn (int $i): array => ['field' => 'f'.$i], range(1, 500));

        self::assertCount(500, new ArrayLayoutReader()->read(['tabs' => [['name' => 't', 'label' => 'T', 'fields' => $fields]]])->placements());
    }

    public function testLongNamesAreQuotedShort(): void
    {
        try {
            new ArrayLayoutReader()->read(['tabs' => [], str_repeat('é', 50) => 1]);
            self::fail('The key is read.');
        } catch (InvalidLayout $invalidLayout) {
            self::assertSame(\sprintf('A layout takes the keys context, sets, tabs; "%s" is not one.', str_repeat('é', 40)), $invalidLayout->getMessage());
        }

        $this->expectExceptionObject(InvalidLayout::because(\sprintf('The field set "%s" is imported, which the layout does not declare.', str_repeat('é', 80))));

        new ArrayLayoutReader()->read(['tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['import' => str_repeat('é', 100), 'prefix' => 'p']]]]]);
    }

    public function testTheImportsCountTowardsFiveHundredFields(): void
    {
        $set = array_map(static fn (int $i): array => ['field' => 'f'.$i], range(1, 250));
        $definition = ['sets' => ['s' => $set], 'tabs' => [['name' => 't', 'label' => 'T', 'fields' => [['import' => 's', 'prefix' => 'a_'], ['import' => 's', 'prefix' => 'b_']]]]];

        self::assertCount(500, new ArrayLayoutReader()->read($definition)->placements());

        $definition['tabs'][] = ['name' => 'u', 'label' => 'U', 'fields' => [['field' => 'one_more']]];

        $this->expectExceptionObject(InvalidLayout::because('A layout places at most 500 fields.'));

        new ArrayLayoutReader()->read($definition);
    }

    public function testTheCountOfFieldsAddsUpAcrossTheTabs(): void
    {
        $fields = array_map(static fn (): array => ['field' => 'a'], range(1, 250));
        $tab = static fn (string $name): array => ['name' => $name, 'label' => 'T', 'fields' => $fields];

        $this->expectExceptionObject(InvalidLayout::because('A layout places at most 500 fields.'));

        new ArrayLayoutReader()->read(['tabs' => [$tab('t'), $tab('u'), $tab('v')]]);
    }
}
