<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidModuleRegistry;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Permission;
use Phil\Spaces\Tab;
use Phil\Spaces\Tests\Unit\Fixture\Modules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleRegistry::class)]
#[CoversClass(InvalidModuleRegistry::class)]
#[CoversClass(UnknownModule::class)]
final class ModuleRegistryTest extends TestCase
{
    public function testTheRegistryAnswersByName(): void
    {
        $registry = Modules::registry();

        self::assertTrue($registry->has('forum'));
        self::assertFalse($registry->has('wiki'));
        self::assertSame('forum', $registry->get('forum')->name);
        self::assertSame(['members', 'forum', 'polls', 'courses', 'audit'], array_keys($registry->all()));
        self::assertSame(['members', 'forum', 'polls', 'audit'], array_keys($registry->availableFor('group')));
        self::assertSame(['members', 'forum', 'courses', 'audit'], array_keys($registry->availableFor('organization')));
        self::assertSame(['members', 'audit'], array_keys($registry->availableFor('course')));
        self::assertSame('forum', $registry->moduleOf('forum.moderate')?->name);
        self::assertSame('members', $registry->moduleOf('members.invite')?->name);
        self::assertNull($registry->moduleOf('forum.delete'));
        self::assertSame(['forum'], $registry->dependentsOf('members'));
        self::assertSame(['polls'], $registry->dependentsOf('forum'));
        self::assertSame([], $registry->dependentsOf('polls'));
    }

    public function testAnUnknownModuleIsRefused(): void
    {
        $this->expectException(UnknownModule::class);
        $this->expectExceptionMessageIsOrContains('No module "wiki" is installed.');

        Modules::registry()->get('wiki');
    }

    public function testTheTabsFollowTheirBeforeAndAfterThenTheOrderGiven(): void
    {
        // forum has no constraint and comes first given; polls follows forum; courses goes before members.
        self::assertSame(['forum', 'polls', 'courses', 'members'], Modules::registry()->tabOrder());
    }

    public function testTabsWithoutConstraintsKeepTheOrderGiven(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('c', 'C', tab: new Tab('c', 'C')),
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A')),
            new ModuleDefinition('none', 'None'),
            new ModuleDefinition('b', 'B', tab: new Tab('b', 'B')),
        ]);

        self::assertSame(['c', 'a', 'b'], $registry->tabOrder());
    }

    public function testATabMayBePlacedOnlyByOthers(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A')),
            new ModuleDefinition('b', 'B', tab: new Tab('b', 'B')),
            new ModuleDefinition('c', 'C', tab: new Tab('c', 'C', before: ['a'], after: ['b'])),
            new ModuleDefinition('d', 'D', tab: new Tab('d', 'D', before: ['c', 'none'])),
            new ModuleDefinition('e', 'E', tab: new Tab('e', 'E', after: ['a'])),
            new ModuleDefinition('f', 'F', tab: new Tab('f', 'F', before: ['e'], after: ['a'])),
        ]);

        // b, d, then c, then a, then f before e.
        self::assertSame(['b', 'd', 'c', 'a', 'f', 'e'], $registry->tabOrder());
    }

    public function testTheSameConstraintStatedTwiceCountsOnce(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A', after: ['b'])),
            new ModuleDefinition('b', 'B', tab: new Tab('b', 'B', before: ['a'])),
        ]);

        self::assertSame(['b', 'a'], $registry->tabOrder());
    }

    public function testAConstraintOnAModuleWithoutATabIsIgnored(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A', after: ['b'])),
            new ModuleDefinition('b', 'B'),
            new ModuleDefinition('c', 'C', tab: new Tab('c', 'C', before: ['b'])),
        ]);

        self::assertSame(['a', 'c'], $registry->tabOrder());
    }

    public function testAnEmptyRegistryHasNoTab(): void
    {
        $registry = new ModuleRegistry([]);

        self::assertSame([], $registry->tabOrder());
        self::assertSame([], $registry->all());
    }

    public function testTheRegistryIsReadFromConfiguration(): void
    {
        $registry = ModuleRegistry::fromArray([
            ['name' => 'members', 'label' => 'Members'],
            ['name' => 'forum', 'label' => 'Forum', 'requires' => ['members'], 'permissions' => ['forum.post' => ['member']]],
        ]);

        self::assertSame(['members', 'forum'], array_keys($registry->all()));
        self::assertSame('forum', $registry->moduleOf('forum.post')?->name);
    }

    public function testAConfigurationReachesTheDefinitionChecks(): void
    {
        $this->expectException(InvalidModule::class);

        ModuleRegistry::fromArray([['name' => 'members']]);
    }

    public function testARegistryHoldsAtMostTwoHundredFiftySixModules(): void
    {
        $definitions = array_map(static fn (int $i): array => ['name' => 'm'.$i, 'label' => 'M'], range(1, 256));
        self::assertCount(256, ModuleRegistry::fromArray($definitions)->all());

        $definitions[] = ['name' => 'm257', 'label' => 'M'];

        try {
            ModuleRegistry::fromArray($definitions);
            self::fail('257 modules were accepted.');
        } catch (InvalidModuleRegistry $invalidModuleRegistry) {
            self::assertSame('A registry holds at most 256 modules.', $invalidModuleRegistry->getMessage());
        }

        $this->expectException(InvalidModuleRegistry::class);
        $this->expectExceptionMessageIsOrContains('A registry holds at most 256 modules.');

        new ModuleRegistry(array_map(ModuleDefinition::fromArray(...), $definitions));
    }

    /**
     * @return iterable<string, array{list<ModuleDefinition>, string}>
     */
    public static function refusedRegistries(): iterable
    {
        yield 'twice' => [[new ModuleDefinition('a', 'A'), new ModuleDefinition('a', 'A2')], 'The module "a" is declared twice.'];
        yield 'missing dependency' => [[new ModuleDefinition('a', 'A', [], ['b'])], 'The module "a" requires "b", which is not installed.'];
        yield 'dependency of fewer kinds' => [[
            new ModuleDefinition('b', 'B', ['group']),
            new ModuleDefinition('a', 'A', ['group', 'organization'], ['b']),
        ], 'The module "a" requires "b", which does not apply to every kind of space "a" applies to.'];
        yield 'dependency of a kind while the module applies to all' => [[
            new ModuleDefinition('b', 'B', ['group']),
            new ModuleDefinition('a', 'A', [], ['b']),
        ], 'The module "a" requires "b", which does not apply to every kind of space "a" applies to.'];
        yield 'dependency of other kinds' => [[
            new ModuleDefinition('b', 'B', ['organization']),
            new ModuleDefinition('a', 'A', ['group'], ['b']),
        ], 'which does not apply to every kind'];
        yield 'cycle of two' => [[
            new ModuleDefinition('a', 'A', [], ['b']),
            new ModuleDefinition('b', 'B', [], ['a']),
        ], 'The modules require one another in a cycle: a → b → a.'];
        yield 'cycle of three after a free module' => [[
            new ModuleDefinition('x', 'X', [], ['a']),
            new ModuleDefinition('a', 'A', [], ['b']),
            new ModuleDefinition('b', 'B', [], ['c']),
            new ModuleDefinition('c', 'C', [], ['a']),
        ], 'The modules require one another in a cycle: a → b → c → a.'];
        yield 'tab cycle' => [[
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A', before: ['b'])),
            new ModuleDefinition('b', 'B', tab: new Tab('b', 'B', before: ['c'])),
            new ModuleDefinition('c', 'C', tab: new Tab('c', 'C', before: ['a'])),
            new ModuleDefinition('d', 'D', tab: new Tab('d', 'D')),
        ], 'The tabs are placed before and after one another in a cycle among: a, b, c.'];
        yield 'tab cycle by after' => [[
            new ModuleDefinition('a', 'A', tab: new Tab('a', 'A', after: ['b'])),
            new ModuleDefinition('b', 'B', tab: new Tab('b', 'B', after: ['a'])),
        ], 'The tabs are placed before and after one another in a cycle among: a, b.'];
    }

    /**
     * @param list<ModuleDefinition> $modules
     */
    #[DataProvider('refusedRegistries')]
    public function testARegistryIsCheckedAsAWhole(array $modules, string $message): void
    {
        $this->expectException(InvalidModuleRegistry::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ModuleRegistry($modules);
    }

    public function testDependenciesOfAllKindsServeAnyModule(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('base', 'Base'),
            new ModuleDefinition('wide', 'Wide', ['group', 'organization']),
            new ModuleDefinition('a', 'A', ['group'], ['base', 'wide']),
            new ModuleDefinition('b', 'B', [], ['base']),
            new ModuleDefinition('c', 'C', ['group'], ['a', 'b'], [new Permission('c.do')]),
        ]);

        self::assertSame(['a', 'b'], $registry->dependentsOf('base'));
        self::assertSame(['c'], $registry->dependentsOf('a'));
    }

    public function testADiamondOfDependenciesIsNoCycle(): void
    {
        $registry = new ModuleRegistry([
            new ModuleDefinition('d', 'D', [], ['b', 'c']),
            new ModuleDefinition('b', 'B', [], ['a']),
            new ModuleDefinition('c', 'C', [], ['a']),
            new ModuleDefinition('a', 'A'),
            new ModuleDefinition('e', 'E'),
        ]);

        self::assertSame(['b', 'c'], $registry->dependentsOf('a'));
        self::assertSame(['a', 'b', 'c', 'd', 'e'], $registry->dependencyOrder());
        self::assertSame(['members', 'forum', 'polls', 'courses', 'audit'], Modules::registry()->dependencyOrder());
    }
}
