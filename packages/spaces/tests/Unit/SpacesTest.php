<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Event\ModuleConfigured;
use Phil\Spaces\Event\ModuleDisabled;
use Phil\Spaces\Event\ModuleEnabled;
use Phil\Spaces\Event\PermissionRolesChanged;
use Phil\Spaces\Event\TabsReordered;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\ModuleDependencyMissing;
use Phil\Spaces\Exception\ModuleNotAvailable;
use Phil\Spaces\Exception\ModuleStillRequired;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\ModuleState;
use Phil\Spaces\Permission;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceState;
use Phil\Spaces\Tests\Unit\Fixture\Modules;
use Phil\Spaces\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Spaces::class)]
#[CoversClass(ModuleEnabled::class)]
#[CoversClass(ModuleDisabled::class)]
#[CoversClass(ModuleConfigured::class)]
#[CoversClass(TabsReordered::class)]
#[CoversClass(PermissionRolesChanged::class)]
#[CoversClass(ModuleDependencyMissing::class)]
#[CoversClass(ModuleNotAvailable::class)]
#[CoversClass(ModuleStillRequired::class)]
final class SpacesTest extends TestCase
{
    private InMemorySpaceStore $store;

    private RecordingDispatcher $dispatcher;

    private Spaces $spaces;

    private SpaceRef $group;

    protected function setUp(): void
    {
        $this->store = new InMemorySpaceStore();
        $this->dispatcher = new RecordingDispatcher();
        $this->spaces = new Spaces(Modules::registry(), $this->store, $this->dispatcher);
        $this->group = new SpaceRef('group', '42');
    }

    public function testASpaceStartsWithNothing(): void
    {
        $state = $this->spaces->state($this->group);

        self::assertSame(0, $state->version);
        self::assertSame([], $state->modules);
        self::assertSame([], $this->spaces->view($this->group)->activeModules());
        self::assertSame(['members', 'forum', 'polls', 'courses', 'audit'], array_keys($this->spaces->registry()->all()));
    }

    public function testEnablingSavesAVersionAndDispatches(): void
    {
        self::assertTrue($this->spaces->enable($this->group, 'members'));

        $state = $this->spaces->state($this->group);
        self::assertSame(1, $state->version);
        self::assertTrue($state->isEnabled('members'));
        self::assertSame([], $state->module('members')?->settings);
        self::assertEquals([new ModuleEnabled('group', '42', 'members')], $this->dispatcher->events());
        self::assertTrue($this->spaces->view($this->group)->isActive('members'));
    }

    public function testEnablingTwiceChangesNothing(): void
    {
        $this->spaces->enable($this->group, 'members');

        self::assertFalse($this->spaces->enable($this->group, 'members'));
        self::assertSame(1, $this->spaces->state($this->group)->version);
        self::assertCount(1, $this->dispatcher->events());
    }

    public function testEnablingWithSettingsConfiguresAtOnce(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum', ['slow_mode' => '1', 'topics_per_page' => '50']);

        self::assertSame(['slow_mode' => true, 'topics_per_page' => 50], $this->spaces->state($this->group)->module('forum')?->settings);
        self::assertEquals([
            new ModuleEnabled('group', '42', 'members'),
            new ModuleEnabled('group', '42', 'forum'),
            new ModuleConfigured('group', '42', 'forum', ['slow_mode', 'topics_per_page']),
        ], $this->dispatcher->events());
    }

    public function testEnablingAnEnabledModuleWithNewSettingsConfiguresIt(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum', ['slow_mode' => true]);

        $this->dispatcher->events = [];

        self::assertFalse($this->spaces->enable($this->group, 'forum', ['slow_mode' => true]));
        self::assertTrue($this->spaces->enable($this->group, 'forum', ['topics_per_page' => 30]));
        self::assertSame(['slow_mode' => true, 'topics_per_page' => 30], $this->spaces->state($this->group)->module('forum')?->settings);
        self::assertEquals([new ModuleConfigured('group', '42', 'forum', ['topics_per_page'])], $this->dispatcher->events());
        self::assertSame(3, $this->spaces->state($this->group)->version);
    }

    public function testEnablingNeedsTheRequiredModules(): void
    {
        try {
            $this->spaces->enable($this->group, 'polls');
            self::fail('A module was enabled without its dependency.');
        } catch (ModuleDependencyMissing $moduleDependencyMissing) {
            self::assertSame('The module "polls" requires "forum", not enabled in the space "group:42".', $moduleDependencyMissing->getMessage());
        }

        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum');

        self::assertTrue($this->spaces->enable($this->group, 'polls'));
    }

    public function testEveryMissingDependencyIsNamed(): void
    {
        $spaces = new Spaces(new ModuleRegistry([
            new ModuleDefinition('a', 'A'),
            new ModuleDefinition('b', 'B'),
            new ModuleDefinition('c', 'C'),
            new ModuleDefinition('d', 'D', [], ['a', 'b', 'c']),
        ]), new InMemorySpaceStore());
        $spaces->enable($this->group, 'b');

        $this->expectException(ModuleDependencyMissing::class);
        $this->expectExceptionMessageIsOrContains('The module "d" requires "a", "c", not enabled in the space "group:42".');

        $spaces->enable($this->group, 'd');
    }

    public function testAModuleAppliesOnlyToItsKinds(): void
    {
        $this->expectException(ModuleNotAvailable::class);
        $this->expectExceptionMessageIsOrContains('The module "courses" does not apply to a space of kind "group".');

        $this->spaces->enable($this->group, 'courses');
    }

    public function testAnUnknownModuleIsRefused(): void
    {
        $this->expectException(UnknownModule::class);

        $this->spaces->enable($this->group, 'wiki');
    }

    public function testABadModuleNameIsRefused(): void
    {
        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('The module "Wiki" is refused');

        $this->spaces->enable($this->group, 'Wiki');
    }

    public function testABadSettingSavesNothing(): void
    {
        $this->spaces->enable($this->group, 'members');

        try {
            $this->spaces->enable($this->group, 'forum', ['topics_per_page' => 1000]);
            self::fail('A bad setting was accepted.');
        } catch (InvalidSetting) {
            self::assertFalse($this->spaces->state($this->group)->isEnabled('forum'));
        }

        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The module "forum" has no setting "colour".');

        $this->spaces->configure($this->group, 'forum', ['colour' => 'red']);
    }

    public function testDisablingKeepsTheSettings(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum', ['slow_mode' => true]);

        $this->dispatcher->events = [];

        self::assertTrue($this->spaces->disable($this->group, 'forum'));

        $state = $this->spaces->state($this->group);
        self::assertFalse($state->isEnabled('forum'));
        self::assertSame(['slow_mode' => true], $state->module('forum')?->settings);
        self::assertSame(3, $state->version);
        self::assertEquals([new ModuleDisabled('group', '42', 'forum')], $this->dispatcher->events());

        self::assertFalse($this->spaces->disable($this->group, 'forum'));
        self::assertFalse($this->spaces->disable($this->group, 'polls'));
        self::assertCount(1, $this->dispatcher->events());

        $this->spaces->enable($this->group, 'forum');
        self::assertSame(['slow_mode' => true], $this->spaces->state($this->group)->module('forum')?->settings);
    }

    public function testAModuleRequiredByAnActiveOneStays(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum');
        $this->spaces->enable($this->group, 'polls');

        try {
            $this->spaces->disable($this->group, 'forum');
            self::fail('A required module was disabled.');
        } catch (ModuleStillRequired $moduleStillRequired) {
            self::assertSame('The module "forum" is required by "polls", enabled in the space "group:42": disable them first.', $moduleStillRequired->getMessage());
        }

        $this->spaces->disable($this->group, 'polls');
        self::assertTrue($this->spaces->disable($this->group, 'forum'));
        self::assertTrue($this->spaces->disable($this->group, 'members'));
    }

    public function testADependentNoLongerActiveDoesNotHoldItsDependency(): void
    {
        // A state where polls is enabled while forum is not, as an older registry could leave it.
        $this->store->save(new SpaceState($this->group, 1, ['members' => new ModuleState(true), 'polls' => new ModuleState(true)]), 0);

        self::assertTrue($this->spaces->disable($this->group, 'members'));
    }

    public function testConfiguringChangesOnlyWhatDiffers(): void
    {
        self::assertSame(['topics_per_page', 'welcome'], $this->spaces->configure($this->group, 'forum', ['topics_per_page' => 40, 'welcome' => 'Hi', 'slow_mode' => null]));
        self::assertSame(['topics_per_page' => 40, 'welcome' => 'Hi'], $this->spaces->state($this->group)->module('forum')?->settings);
        self::assertFalse($this->spaces->state($this->group)->isEnabled('forum'));

        self::assertSame([], $this->spaces->configure($this->group, 'forum', ['topics_per_page' => '40']));
        self::assertSame(['welcome'], $this->spaces->configure($this->group, 'forum', ['welcome' => null]));
        self::assertSame(['topics_per_page' => 40], $this->spaces->state($this->group)->module('forum')?->settings);
        self::assertSame(2, $this->spaces->state($this->group)->version);
        self::assertEquals([
            new ModuleConfigured('group', '42', 'forum', ['topics_per_page', 'welcome']),
            new ModuleConfigured('group', '42', 'forum', ['welcome']),
        ], $this->dispatcher->events());
    }

    public function testResettingASettingDoesNotStopTheOthersFromChanging(): void
    {
        $this->spaces->configure($this->group, 'forum', ['topics_per_page' => 40, 'welcome' => 'Hi']);

        self::assertSame(['welcome', 'topics_per_page'], $this->spaces->configure($this->group, 'forum', ['welcome' => null, 'topics_per_page' => 50]));
        self::assertSame(['topics_per_page' => 50], $this->spaces->state($this->group)->module('forum')?->settings);
    }

    public function testASettingNamedByANumberIsUnknown(): void
    {
        $this->expectException(InvalidSetting::class);
        $this->expectExceptionMessageIsOrContains('The module "forum" has no setting "0".');

        $this->spaces->configure($this->group, 'forum', [0 => true]);
    }

    public function testConfiguringKeepsTheModuleEnabled(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->enable($this->group, 'forum');
        $this->spaces->configure($this->group, 'forum', ['layout' => 'cards']);

        self::assertTrue($this->spaces->state($this->group)->isEnabled('forum'));
        self::assertSame('cards', $this->spaces->view($this->group)->setting('forum', 'layout'));
    }

    public function testConfiguringChecksTheKind(): void
    {
        $this->expectException(ModuleNotAvailable::class);

        $this->spaces->configure($this->group, 'courses', ['catalogue' => false]);
    }

    public function testTheTabsAreReordered(): void
    {
        self::assertTrue($this->spaces->reorderTabs($this->group, ['members', 'forum']));
        self::assertSame(['members', 'forum'], $this->spaces->state($this->group)->tabOrder);
        self::assertFalse($this->spaces->reorderTabs($this->group, ['members', 'forum']));
        self::assertTrue($this->spaces->reorderTabs($this->group, []));
        self::assertSame([], $this->spaces->state($this->group)->tabOrder);
        self::assertSame(2, $this->spaces->state($this->group)->version);
        self::assertEquals([new TabsReordered('group', '42'), new TabsReordered('group', '42')], $this->dispatcher->events());
    }

    public function testATabOrderNamesTabsOnce(): void
    {
        try {
            $this->spaces->reorderTabs($this->group, ['forum', 'audit']);
            self::fail('A module without a tab was ordered.');
        } catch (UnknownModule $unknownModule) {
            self::assertSame('The module "audit" has no tab to order.', $unknownModule->getMessage());
        }

        try {
            $this->spaces->reorderTabs($this->group, ['forum', 'forum']);
            self::fail('A tab was ordered twice.');
        } catch (InvalidSpace $invalidSpace) {
            self::assertSame('An order of tabs names each module once.', $invalidSpace->getMessage());
        }

        try {
            $this->spaces->reorderTabs($this->group, ['Forum']);
            self::fail('A bad name was accepted.');
        } catch (InvalidSpace $invalidSpace) {
            self::assertStringStartsWith('The module "Forum"', $invalidSpace->getMessage());
        }

        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('An order of tabs names at most 256 modules.');

        $this->spaces->reorderTabs($this->group, array_fill(0, 257, 'forum'));
    }

    public function testATabOrderMayNameEveryModule(): void
    {
        $modules = array_map(static fn (int $i): ModuleDefinition => ModuleDefinition::fromArray(['name' => 'm'.$i, 'label' => 'M', 'tab' => ['route' => 'r'.$i, 'label' => 'M']]), range(1, 256));
        $spaces = new Spaces(new ModuleRegistry($modules), new InMemorySpaceStore());
        $order = array_reverse(array_map(static fn (ModuleDefinition $m): string => $m->name, $modules));

        self::assertTrue($spaces->reorderTabs($this->group, $order));
        self::assertSame($order, $spaces->state($this->group)->tabOrder);
    }

    public function testTheRolesOfAPermissionAreChosenAndReset(): void
    {
        self::assertTrue($this->spaces->setRoles($this->group, 'forum.post', ['organizer', 'moderator', 'organizer']));
        self::assertSame(['organizer', 'moderator'], $this->spaces->state($this->group)->roles['forum.post']);
        self::assertFalse($this->spaces->setRoles($this->group, 'forum.post', ['organizer', 'moderator']));
        self::assertTrue($this->spaces->setRoles($this->group, 'forum.post', []));
        self::assertSame([], $this->spaces->state($this->group)->roles['forum.post']);
        self::assertTrue($this->spaces->resetRoles($this->group, 'forum.post'));
        self::assertSame([], $this->spaces->state($this->group)->roles);
        self::assertFalse($this->spaces->resetRoles($this->group, 'forum.post'));
        self::assertSame(3, $this->spaces->state($this->group)->version);
        self::assertEquals(array_fill(0, 3, new PermissionRolesChanged('group', '42', 'forum.post')), $this->dispatcher->events());
    }

    public function testRolesAreGivenOnlyToADeclaredPermission(): void
    {
        foreach ([
            fn (): bool => $this->spaces->setRoles($this->group, 'forum.delete', ['member']),
            fn (): bool => $this->spaces->resetRoles($this->group, 'forum.delete'),
        ] as $call) {
            try {
                $call();
                self::fail('An undeclared permission was accepted.');
            } catch (UnknownModule $exception) {
                self::assertSame('No installed module declares the permission "forum.delete".', $exception->getMessage());
            }
        }

        $this->expectException(InvalidSpace::class);

        $this->spaces->resetRoles($this->group, 'forum');
    }

    public function testTheRolesAreChecked(): void
    {
        $roles = array_map(static fn (int $i): string => 'r'.$i, range(1, 32));
        self::assertTrue($this->spaces->setRoles($this->group, 'forum.post', $roles));

        try {
            $this->spaces->setRoles($this->group, 'forum.post', [...$roles, 'r33']);
            self::fail('33 roles were accepted.');
        } catch (InvalidSpace $invalidSpace) {
            self::assertSame('A permission is held by at most 32 roles.', $invalidSpace->getMessage());
        }

        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('The role "Member" is refused');

        $this->spaces->setRoles($this->group, 'forum.post', ['Member']);
    }

    public function testASpaceChoosesTheRolesOfAtMostOneThousandTwentyFourPermissions(): void
    {
        $permissions = array_map(static fn (int $i): Permission => new Permission('m'.intdiv($i, 64).'.p'.$i), range(0, 1024));
        $modules = [];

        foreach (array_chunk($permissions, 64) as $index => $chunk) {
            $modules[] = new ModuleDefinition('m'.$index, 'M', [], [], $chunk);
        }

        $roles = [];

        foreach (\array_slice($permissions, 0, 1023) as $permission) {
            $roles[$permission->name] = ['member'];
        }

        $store = new InMemorySpaceStore();
        $store->save(new SpaceState($this->group, 1, roles: $roles), 0);

        $spaces = new Spaces(new ModuleRegistry($modules), $store);

        self::assertTrue($spaces->setRoles($this->group, $permissions[1023]->name, ['member']));
        self::assertTrue($spaces->setRoles($this->group, $permissions[0]->name, ['organizer']));

        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('A space chooses the roles of at most 1024 permissions.');

        $spaces->setRoles($this->group, $permissions[1024]->name, ['member']);
    }

    public function testAConcurrentChangeSavesNothing(): void
    {
        $store = new class implements SpaceStoreInterface {
            public ?SpaceState $saved = null;

            public function find(SpaceRef $space): SpaceState
            {
                return new SpaceState($space, 5);
            }

            public function save(SpaceState $state, int $expectedVersion): void
            {
                if (5 !== $expectedVersion || 6 !== $state->version) {
                    throw ConcurrentModification::because('stale');
                }

                $this->saved = $state;
            }

            public function remove(SpaceRef $space): void
            {
            }
        };
        $spaces = new Spaces(Modules::registry(), $store, $this->dispatcher);

        $spaces->enable($this->group, 'members');
        self::assertSame(6, $store->saved?->version);

        $failing = new class implements SpaceStoreInterface {
            public function find(SpaceRef $space): ?SpaceState
            {
                return null;
            }

            public function save(SpaceState $state, int $expectedVersion): void
            {
                throw ConcurrentModification::because('stale');
            }

            public function remove(SpaceRef $space): void
            {
            }
        };
        $this->dispatcher->events = [];

        try {
            new Spaces(Modules::registry(), $failing, $this->dispatcher)->enable($this->group, 'members');
            self::fail('A concurrent change was ignored.');
        } catch (ConcurrentModification) {
            self::assertSame([], $this->dispatcher->events());
        }
    }

    public function testASpaceIsForgotten(): void
    {
        $this->spaces->enable($this->group, 'members');
        $this->spaces->forget($this->group);

        self::assertNull($this->store->find($this->group));
    }

    public function testTheSpacesWorkWithoutADispatcher(): void
    {
        $spaces = new Spaces(Modules::registry(), new InMemorySpaceStore());

        self::assertTrue($spaces->enable($this->group, 'members'));
        self::assertTrue($spaces->disable($this->group, 'members'));
    }
}
