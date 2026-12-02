<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\ModuleState;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\Spaces\SpaceTab;
use Phil\Spaces\SpaceView;
use Phil\Spaces\Tests\Unit\Fixture\Modules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpaceView::class)]
#[CoversClass(SpaceTab::class)]
final class SpaceViewTest extends TestCase
{
    public function testTheActiveModulesAreThoseEnabledInstalledAndApplying(): void
    {
        $view = $this->view('group', [
            'members' => true,
            'forum' => true,
            'courses' => true,
            'gone' => true,
            'audit' => false,
        ]);

        self::assertSame($view->space->key(), 'group:42');
        self::assertSame(['members', 'forum'], array_keys($view->activeModules()));
        self::assertTrue($view->isActive('forum'));
        self::assertFalse($view->isActive('courses'));
        self::assertFalse($view->isActive('gone'));
        self::assertFalse($view->isActive('audit'));
        self::assertFalse($view->isActive('polls'));
    }

    public function testAModuleWhoseDependencyIsNotActiveIsNotActive(): void
    {
        // polls needs forum, which needs members; members is off.
        $view = $this->view('group', ['polls' => true, 'forum' => true]);

        self::assertSame([], $view->activeModules());

        // The dependency comes after its dependent in the registry, and is asked first.
        $registry = new ModuleRegistry([
            new ModuleDefinition('a', 'A', [], ['b']),
            new ModuleDefinition('c', 'C', [], ['b']),
            new ModuleDefinition('b', 'B', [], ['d']),
            new ModuleDefinition('d', 'D'),
        ]);
        $space = new SpaceRef('group', '42');
        $state = new SpaceState($space, 1, ['a' => new ModuleState(true), 'b' => new ModuleState(true), 'c' => new ModuleState(true), 'd' => new ModuleState(true)]);

        self::assertSame(['a', 'c', 'b', 'd'], array_keys(new SpaceView($registry, $state)->activeModules()));
        self::assertSame(['a', 'c', 'b', 'd'], array_keys(new SpaceView($registry, $state->withModule('a', new ModuleState(true)))->activeModules()));
        self::assertSame([], array_keys(new SpaceView($registry, $state->withModule('d', new ModuleState(false)))->activeModules()));
        self::assertSame(['c', 'b', 'd'], array_keys(new SpaceView($registry, $state->withModule('a', new ModuleState(false)))->activeModules()));
    }

    public function testTheTabsComeInTheDefaultOrder(): void
    {
        $view = $this->view('group', ['members' => true, 'forum' => true, 'polls' => true, 'audit' => true]);

        self::assertEquals([
            new SpaceTab('forum', 'space_forum', 'Forum'),
            new SpaceTab('polls', 'space_polls', 'Polls'),
            new SpaceTab('members', 'space_members', 'Members'),
        ], $view->tabs());
    }

    public function testTheTabsTheSpaceOrderedComeFirst(): void
    {
        $view = $this->view('group', ['members' => true, 'forum' => true, 'polls' => true], ['members', 'courses', 'gone']);

        self::assertSame(['members', 'forum', 'polls'], array_map(static fn (SpaceTab $tab): string => $tab->module, $view->tabs()));
    }

    public function testATabTheSpaceOrderedDoesNotHideTheOthers(): void
    {
        $view = $this->view('group', ['members' => true, 'forum' => true, 'polls' => true], ['forum']);

        self::assertSame(['forum', 'polls', 'members'], array_map(static fn (SpaceTab $tab): string => $tab->module, $view->tabs()));
    }

    public function testTheSettingsGiveTheChoiceOrTheDefault(): void
    {
        $view = $this->view('group', ['members' => true], settings: ['forum' => ['slow_mode' => true, 'per_page' => 1000, 'unknown' => 'x', 'layout' => 'cards']]);

        self::assertSame(['slow_mode' => true, 'topics_per_page' => 20, 'welcome' => '', 'layout' => 'cards'], $view->settings('forum'));
        self::assertTrue($view->setting('forum', 'slow_mode'));
        self::assertSame(20, $view->setting('forum', 'topics_per_page'));
        self::assertSame([], $view->settings('audit'));
        self::assertTrue($this->view('organization', [])->setting('courses', 'catalogue'));
    }

    public function testAValueNoLongerAcceptedGivesTheDefault(): void
    {
        $registry = new ModuleRegistry([new ModuleDefinition('forum', 'Forum', settings: [SettingDefinition::integer('per_page', 20, 5, 50), SettingDefinition::boolean('open', true)])]);
        $state = new SpaceState(new SpaceRef('group', '1'), 1, ['forum' => new ModuleState(true, ['per_page' => 80, 'open' => false])]);

        self::assertSame(['per_page' => 20, 'open' => false], new SpaceView($registry, $state)->settings('forum'));
    }

    public function testAnUnknownSettingOrModuleIsRefused(): void
    {
        $view = $this->view('group', []);

        try {
            $view->setting('forum', 'colour');
            self::fail('An unknown setting was read.');
        } catch (InvalidSetting $invalidSetting) {
            self::assertSame('The module "forum" has no setting "colour".', $invalidSetting->getMessage());
        }

        $this->expectException(UnknownModule::class);

        $view->settings('wiki');
    }

    public function testThePermissionsFollowTheDefaultsOrTheChoiceOfTheSpace(): void
    {
        $view = $this->view('group', ['members' => true, 'forum' => true], roles: ['forum.moderate' => ['moderator'], 'gone.do' => ['member']]);

        self::assertSame(['member', 'organizer'], $view->rolesFor('forum.post'));
        self::assertSame(['moderator'], $view->rolesFor('forum.moderate'));
        self::assertSame([], $view->rolesFor('gone.do'));
        self::assertSame(['organizer'], $view->rolesFor('polls.create'));

        self::assertTrue($view->allows(['member'], 'forum.post'));
        self::assertTrue($view->allows(['guest', 'organizer'], 'forum.post'));
        self::assertFalse($view->allows(['guest'], 'forum.post'));
        self::assertFalse($view->allows([], 'forum.post'));
        self::assertTrue($view->allows(['moderator'], 'forum.moderate'));
        self::assertFalse($view->allows(['organizer'], 'forum.moderate'));
        self::assertFalse($view->allows(['member'], 'gone.do'));
        self::assertFalse($view->allows(['organizer'], 'polls.create'), 'polls is not active');
        self::assertTrue($view->allows(['organizer'], 'members.invite'));
    }

    /**
     * @param array<string, bool>                           $enabled
     * @param list<string>                                  $tabs
     * @param array<string, list<string>>                   $roles
     * @param array<string, array<string, bool|int|string>> $settings
     */
    private function view(string $kind, array $enabled, array $tabs = [], array $roles = [], array $settings = []): SpaceView
    {
        $modules = [];

        foreach ($enabled as $name => $on) {
            $modules[$name] = new ModuleState($on, $settings[$name] ?? []);
        }

        foreach ($settings as $name => $values) {
            $modules[$name] ??= new ModuleState(false, $values);
        }

        return new SpaceView(Modules::registry(), new SpaceState(new SpaceRef($kind, '42'), 1, $modules, $tabs, $roles));
    }
}
