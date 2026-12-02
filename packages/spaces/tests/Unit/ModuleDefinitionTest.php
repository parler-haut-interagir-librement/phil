<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\Permission;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SettingType;
use Phil\Spaces\Tab;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleDefinition::class)]
#[CoversClass(InvalidModule::class)]
#[CoversClass(InvalidSetting::class)]
final class ModuleDefinitionTest extends TestCase
{
    public function testAModuleDeclaresWhatItBrings(): void
    {
        $tab = new Tab('space_forum', 'Forum');
        $module = new ModuleDefinition(
            'forum',
            'Forum',
            ['group', 'group', 'organization'],
            ['members', 'members'],
            [new Permission('forum.post', ['member'])],
            [SettingDefinition::boolean('slow_mode', false)],
            $tab,
        );

        self::assertSame('forum', $module->name);
        self::assertSame('Forum', $module->label);
        self::assertSame(['group', 'organization'], $module->kinds);
        self::assertSame(['members'], $module->requires);
        self::assertSame(['forum.post'], array_keys($module->permissions));
        self::assertSame(['slow_mode'], array_keys($module->settings));
        self::assertSame($module->settings['slow_mode'], $module->setting('slow_mode'));
        self::assertSame($tab, $module->tab);
        self::assertTrue($module->appliesTo('group'));
        self::assertFalse($module->appliesTo('course'));
    }

    public function testAModuleWithoutKindsAppliesToEveryKind(): void
    {
        $module = new ModuleDefinition('audit', 'Audit');

        self::assertTrue($module->appliesTo('anything'));
        self::assertSame([], $module->kinds);
        self::assertSame([], $module->requires);
        self::assertSame([], $module->permissions);
        self::assertSame([], $module->settings);
        self::assertNull($module->tab);
    }

    public function testAnUnknownSettingIsRefused(): void
    {
        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The module "audit" has no setting "nope".');

        new ModuleDefinition('audit', 'Audit')->setting('nope');
    }

    public function testTheBoundsHoldExactly(): void
    {
        $names = static fn (string $prefix, int $count): array => array_map(static fn (int $i): string => $prefix.$i, range(1, $count));

        $module = new ModuleDefinition(
            'big',
            'Big',
            $names('k', 16),
            $names('r', 16),
            array_map(static fn (string $action): Permission => new Permission('big.'.$action), $names('a', 64)),
            array_map(static fn (string $name): SettingDefinition => SettingDefinition::boolean($name, true), $names('s', 64)),
        );

        self::assertCount(16, $module->kinds);
        self::assertCount(16, $module->requires);
        self::assertCount(64, $module->permissions);
        self::assertCount(64, $module->settings);
    }

    /**
     * @return iterable<string, array{callable(): ModuleDefinition, string}>
     */
    public static function refusedModules(): iterable
    {
        $names = static fn (string $prefix, int $count): array => array_map(static fn (int $i): string => $prefix.$i, range(1, $count));

        yield 'bad name' => [static fn (): ModuleDefinition => new ModuleDefinition('Forum', 'Forum'), 'The module "Forum" is refused'];
        yield 'bad label' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', ''), 'A label is 1 to 200 characters'];
        yield 'too many kinds' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', $names('k', 17)), 'The module "forum" names more than 16 of kind of space.'];
        yield 'bad kind' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', ['Group']), 'The kind of space "Group" is refused'];
        yield 'too many requires' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], $names('r', 17)), 'The module "forum" names more than 16 of module.'];
        yield 'requires itself' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], ['forum']), 'The module "forum" requires itself.'];
        yield 'too many permissions' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], [], array_map(static fn (string $a): Permission => new Permission('forum.'.$a), $names('a', 65))), 'The module "forum" declares more than 64 permissions.'];
        yield 'foreign permission' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], [], [new Permission('polls.create')]), 'The permission "polls.create" does not start with the name of its module, "forum.".'];
        yield 'permission twice' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], [], [new Permission('forum.post'), new Permission('forum.post', ['member'])]), 'The module "forum" declares the permission "forum.post" twice.'];
        yield 'too many settings' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], [], [], array_map(static fn (string $n): SettingDefinition => SettingDefinition::boolean($n, true), $names('s', 65))), 'The module "forum" declares more than 64 settings.'];
        yield 'setting twice' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', [], [], [], [SettingDefinition::boolean('s', true), SettingDefinition::boolean('s', false)]), 'The module "forum" declares the setting "s" twice.'];
        yield 'tab before itself' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', tab: new Tab('r', 'l', ['forum'])), 'The tab of the module "forum" is placed against itself.'];
        yield 'tab after itself' => [static fn (): ModuleDefinition => new ModuleDefinition('forum', 'Forum', tab: new Tab('r', 'l', after: ['forum'])), 'The tab of the module "forum" is placed against itself.'];
    }

    /**
     * @param callable(): ModuleDefinition $build
     */
    #[DataProvider('refusedModules')]
    public function testADefinitionIsChecked(callable $build, string $message): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build();
    }

    public function testADefinitionIsReadFromConfiguration(): void
    {
        $module = ModuleDefinition::fromArray([
            'name' => 'forum',
            'label' => 'spaces.forum',
            'kinds' => ['group'],
            'requires' => ['members'],
            'permissions' => ['forum.post' => ['member'], 'forum.moderate' => []],
            'settings' => [
                'slow_mode' => ['type' => 'boolean', 'default' => true],
                'per_page' => ['type' => 'integer', 'default' => 20, 'min' => 5, 'max' => 100],
                'welcome' => ['type' => 'text', 'default' => '', 'max_length' => 300],
                'layout' => ['type' => 'choice', 'default' => 'cards', 'choices' => ['list', 'cards']],
            ],
            'tab' => ['route' => 'space_forum', 'label' => 'Forum', 'before' => ['members'], 'after' => ['courses']],
        ]);

        self::assertSame('forum', $module->name);
        self::assertSame('spaces.forum', $module->label);
        self::assertSame(['group'], $module->kinds);
        self::assertSame(['members'], $module->requires);
        self::assertSame(['member'], $module->permissions['forum.post']->defaultRoles);
        self::assertSame([], $module->permissions['forum.moderate']->defaultRoles);
        self::assertSame(SettingType::Boolean, $module->settings['slow_mode']->type);
        self::assertTrue($module->settings['slow_mode']->default);
        self::assertSame(100, $module->settings['per_page']->max);
        self::assertSame(5, $module->settings['per_page']->min);
        self::assertSame(20, $module->settings['per_page']->default);
        self::assertSame(300, $module->settings['welcome']->maxLength);
        self::assertSame('', $module->settings['welcome']->default);
        self::assertSame(['list', 'cards'], $module->settings['layout']->choices);
        self::assertSame('cards', $module->settings['layout']->default);
        self::assertNotNull($module->tab);
        self::assertSame('space_forum', $module->tab->route);
        self::assertSame('Forum', $module->tab->label);
        self::assertSame(['members'], $module->tab->before);
        self::assertSame(['courses'], $module->tab->after);
    }

    public function testAConfigurationReachesTheBoundsOfADefinition(): void
    {
        $actions = array_map(static fn (int $i): string => 'forum.a'.$i, range(1, 64));
        $settings = array_fill_keys(array_map(static fn (int $i): string => 's'.$i, range(1, 64)), ['type' => 'boolean', 'default' => true]);
        $choices = array_map(static fn (int $i): string => 'c'.$i, range(1, 64));
        $settings['s1'] = ['type' => 'choice', 'default' => 'c64', 'choices' => $choices];

        $module = ModuleDefinition::fromArray(['name' => 'forum', 'label' => 'Forum', 'permissions' => array_fill_keys($actions, []), 'settings' => $settings]);

        self::assertCount(64, $module->permissions);
        self::assertCount(64, $module->settings);
        self::assertSame($choices, $module->settings['s1']->choices);

        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The module "forum" names more than 16 of kind of space.');

        ModuleDefinition::fromArray(['name' => 'forum', 'label' => 'Forum', 'kinds' => array_map(static fn (int $i): string => 'k'.$i, range(1, 64))]);
    }

    public function testTheShortestConfigurationIsANameAndALabel(): void
    {
        $module = ModuleDefinition::fromArray(['name' => 'audit', 'label' => 'Audit']);

        self::assertSame([], $module->kinds);
        self::assertSame([], $module->permissions);
        self::assertSame([], $module->settings);
        self::assertNull($module->tab);
        self::assertSame([], ModuleDefinition::fromArray(['name' => 'audit', 'label' => 'Audit', 'tab' => ['route' => 'r', 'label' => 'l']])->tab?->before);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        $base = ['name' => 'forum', 'label' => 'Forum'];

        yield 'unknown key' => [[...$base, 'icon' => 'x'], 'A module definition has an unknown key "icon"; it takes: name, label, kinds, requires, permissions, settings, tab.'];
        yield 'no name' => [['label' => 'Forum'], 'A module definition has a "name" that is a text.'];
        yield 'empty name' => [['name' => '', 'label' => 'Forum'], 'A module definition has a "name" that is a text.'];
        yield 'number name' => [['name' => 4, 'label' => 'Forum'], 'A module definition has a "name" that is a text.'];
        yield 'no label' => [['name' => 'forum'], 'The module "forum" has a "label" that is a text.'];
        yield 'kinds not a list' => [[...$base, 'kinds' => ['a' => 'group']], 'The module "forum" "kinds" is a list of at most 64 names.'];
        yield 'kinds a text' => [[...$base, 'kinds' => 'group'], 'The module "forum" "kinds" is a list of at most 64 names.'];
        yield 'kinds of numbers' => [[...$base, 'kinds' => [1]], 'The module "forum" "kinds" is a list of names.'];
        yield 'kinds too long' => [[...$base, 'kinds' => array_fill(0, 65, 'g')], 'The module "forum" "kinds" is a list of at most 64 names.'];
        yield 'requires not a list' => [[...$base, 'requires' => 'members'], 'The module "forum" "requires" is a list'];
        yield 'permissions not a map' => [[...$base, 'permissions' => 'forum.post'], 'The module "forum" "permissions" maps at most 64 permissions to their default roles.'];
        yield 'permissions too many' => [[...$base, 'permissions' => array_fill_keys(array_map(static fn (int $i): string => 'forum.a'.$i, range(1, 65)), [])], 'The module "forum" "permissions" maps at most 64 permissions'];
        yield 'permissions a list' => [[...$base, 'permissions' => [['member']]], 'The module "forum" "permissions" maps permission names to lists of roles.'];
        yield 'permission roles a text' => [[...$base, 'permissions' => ['forum.post' => 'member']], 'The module "forum" permission "forum.post" is a list of at most 64 names.'];
        yield 'settings not a map' => [[...$base, 'settings' => 'x'], 'The module "forum" "settings" maps at most 64 setting names to their definitions.'];
        yield 'settings too many' => [[...$base, 'settings' => array_fill_keys(array_map(static fn (int $i): string => 's'.$i, range(1, 65)), ['type' => 'boolean', 'default' => true])], 'The module "forum" "settings" maps at most 64'];
        yield 'settings a list' => [[...$base, 'settings' => [['type' => 'boolean', 'default' => true]]], 'The module "forum" "settings" maps setting names to definitions.'];
        yield 'setting not a map' => [[...$base, 'settings' => ['s' => true]], 'The module "forum" "settings" maps setting names to definitions.'];
        yield 'setting without type' => [[...$base, 'settings' => ['s' => ['default' => true]]], 'The module "forum" setting "s" has a "type" that is a text.'];
        yield 'setting of unknown type' => [[...$base, 'settings' => ['s' => ['type' => 'date']]], 'The module "forum" setting "s" has a type of: boolean, integer, text or choice.'];
        yield 'boolean extra key' => [[...$base, 'settings' => ['s' => ['type' => 'boolean', 'default' => true, 'min' => 1]]], 'The module "forum" setting "s" has an unknown key "min"; it takes: type, default.'];
        yield 'boolean default a text' => [[...$base, 'settings' => ['s' => ['type' => 'boolean', 'default' => 'yes']]], 'The module "forum" setting "s" has a default of true or false.'];
        yield 'boolean without default' => [[...$base, 'settings' => ['s' => ['type' => 'boolean']]], 'The module "forum" setting "s" has a default of true or false.'];
        yield 'integer extra key' => [[...$base, 'settings' => ['s' => ['type' => 'integer', 'default' => 1, 'min' => 0, 'max' => 2, 'step' => 1]]], 'it takes: type, default, min, max.'];
        yield 'integer default a text' => [[...$base, 'settings' => ['s' => ['type' => 'integer', 'default' => '1', 'min' => 0, 'max' => 2]]], 'The module "forum" setting "s" has a "default" that is a whole number.'];
        yield 'integer without min' => [[...$base, 'settings' => ['s' => ['type' => 'integer', 'default' => 1, 'max' => 2]]], 'has a "min" that is a whole number.'];
        yield 'integer without max' => [[...$base, 'settings' => ['s' => ['type' => 'integer', 'default' => 1, 'min' => 0]]], 'has a "max" that is a whole number.'];
        yield 'text extra key' => [[...$base, 'settings' => ['s' => ['type' => 'text', 'default' => '', 'max_length' => 2, 'min' => 0]]], 'it takes: type, default, max_length.'];
        yield 'text without default' => [[...$base, 'settings' => ['s' => ['type' => 'text', 'max_length' => 2]]], 'has a "default" that is a text.'];
        yield 'text without length' => [[...$base, 'settings' => ['s' => ['type' => 'text', 'default' => '']]], 'has a "max_length" that is a whole number.'];
        yield 'choice extra key' => [[...$base, 'settings' => ['s' => ['type' => 'choice', 'default' => 'a', 'choices' => ['a'], 'min' => 0]]], 'it takes: type, default, choices.'];
        yield 'choice without choices' => [[...$base, 'settings' => ['s' => ['type' => 'choice', 'default' => 'a']]], 'The module "forum" setting "s" "choices" is a list of at most 64 names.'];
        yield 'choice empty default' => [[...$base, 'settings' => ['s' => ['type' => 'choice', 'default' => '', 'choices' => ['a']]]], 'has a "default" that is a text.'];
        yield 'tab a text' => [[...$base, 'tab' => 'space_forum'], 'The module "forum" "tab" is a map of route, label, before and after.'];
        yield 'tab extra key' => [[...$base, 'tab' => ['route' => 'r', 'label' => 'l', 'icon' => 'i']], 'The module "forum" "tab" has an unknown key "icon"; it takes: route, label, before, after.'];
        yield 'tab without route' => [[...$base, 'tab' => ['label' => 'l']], 'The module "forum" "tab" has a "route" that is a text.'];
        yield 'tab without label' => [[...$base, 'tab' => ['route' => 'r']], 'The module "forum" "tab" has a "label" that is a text.'];
        yield 'tab before a text' => [[...$base, 'tab' => ['route' => 'r', 'label' => 'l', 'before' => 'x']], 'The module "forum" "tab" "before" is a list'];
        yield 'tab after a text' => [[...$base, 'tab' => ['route' => 'r', 'label' => 'l', 'after' => 'x']], 'The module "forum" "tab" "after" is a list'];
        yield 'numeric key' => [[...$base, 0 => 'x'], 'A module definition has an unknown key "0"'];
    }

    /**
     * @param array<mixed> $definition
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationIsReadStrictly(array $definition, string $message): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains($message);

        ModuleDefinition::fromArray($definition);
    }

    public function testTheNameInAnErrorIsShortened(): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The module "'.str_repeat('x', 79).'…" has a "label" that is a text.');

        ModuleDefinition::fromArray(['name' => str_repeat('x', 100)]);
    }
}
