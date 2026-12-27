<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Application;

use Closure;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\ModuleDependencyMissing;
use Phil\Spaces\Exception\ModuleStillRequired;
use Phil\Spaces\Exception\SpacesExceptionInterface;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceTab;
use Phil\SpacesBundle\Application\SpaceAdministration;
use Phil\SpacesBundle\Application\TabMove;
use Phil\SpacesBundle\Tests\Unit\Fixture\WatchedStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpaceAdministration::class)]
final class SpaceAdministrationTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAModuleIsTurnedOnAndOff(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];
        $administration->enable($chess, 'forum', 0);
        $administration->enable($chess, 'calendar', 1);
        self::assertSame(['forum', 'calendar'], array_keys($this->world->spaces->view($chess)->activeModules()));
        $this->refused(ModuleStillRequired::class, static fn () => $administration->disable($chess, 'forum', 2));
        $administration->disable($chess, 'calendar', 2);
        $administration->disable($chess, 'forum', 3);
        self::assertSame([], $this->world->spaces->view($chess)->activeModules());
        $this->refused(ModuleDependencyMissing::class, static fn () => $administration->enable($chess, 'calendar', 4));
    }

    /**
     * @param Closure(SpaceAdministration, World, int): void $change
     */
    #[DataProvider('changes')]
    public function testAChangeOnAnOlderStateIsRefused(Closure $change): void
    {
        $this->world->spaces->enable($this->world->chess, 'forum', ['posts_per_page' => 50]);
        $this->world->spaces->enable($this->world->chess, 'gallery');
        $this->world->spaces->setRoles($this->world->chess, 'forum.post', []);
        $this->world->spaces->reorderTabs($this->world->chess, ['gallery', 'forum']);

        $before = $this->world->state();

        foreach ([3, 5, -1] as $version) {
            $this->refused(ConcurrentModification::class, fn () => $change($this->world->administration, $this->world, $version), 'The space changed since its page was shown.');
        }

        self::assertEquals([$before, 4], [$this->world->state(), $this->world->store->saves]);
        $change($this->world->administration, $this->world, 4);
        self::assertSame(5, $this->world->state()->version);
    }

    /**
     * @return iterable<string, array{Closure(SpaceAdministration, World, int): void}>
     */
    public static function changes(): iterable
    {
        yield 'enable' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->enable($world->chess, 'wiki', $version)];
        yield 'disable' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->disable($world->chess, 'gallery', $version)];
        yield 'configure' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->configure($world->chess, 'forum', ['open' => false], $version)];
        yield 'reset the settings' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->resetSettings($world->chess, 'forum', $version)];
        yield 'give roles' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->giveRoles($world->chess, 'forum', ['forum.post' => ['organizer']], $version)];
        yield 'reset the roles' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->resetRoles($world->chess, 'forum', $version)];
        yield 'move a tab' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->moveTab($world->chess, 'forum', TabMove::Up, $version)];
        yield 'reset the tabs' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->resetTabs($world->chess, $version)];
    }

    /**
     * @param Closure(SpaceAdministration, World): void $change
     */
    #[DataProvider('foreignModules')]
    public function testAModuleThatDoesNotApplyToTheSpace(Closure $change, string $message = 'No such module applies to the space.'): void
    {
        $this->refused(UnknownModule::class, fn () => $change($this->world->administration, $this->world), $message);
        self::assertSame(0, $this->world->store->saves);
    }

    /**
     * @return iterable<string, array{0: Closure(SpaceAdministration, World): void, 1?: string}>
     */
    public static function foreignModules(): iterable
    {
        yield 'enable' => [static fn (SpaceAdministration $administration, World $world) => $administration->enable($world->chess, 'lessons', 0)];
        yield 'disable' => [static fn (SpaceAdministration $administration, World $world) => $administration->disable($world->chess, 'lessons', 0)];
        yield 'configure' => [static fn (SpaceAdministration $administration, World $world) => $administration->configure($world->chess, 'lessons', ['weeks' => 2], 0)];
        yield 'reset the settings' => [static fn (SpaceAdministration $administration, World $world) => $administration->resetSettings($world->chess, 'none', 0)];
        yield 'give roles' => [static fn (SpaceAdministration $administration, World $world) => $administration->giveRoles($world->chess, 'none', [], 0)];
        yield 'reset the roles' => [static fn (SpaceAdministration $administration, World $world) => $administration->resetRoles($world->chess, 'none', 0)];
        yield 'move a tab' => [static fn (SpaceAdministration $administration, World $world) => $administration->moveTab($world->chess, 'lessons', TabMove::Up, 0), 'This module shows no tab in the space.'];
        yield 'move the tab of a module turned off' => [static fn (SpaceAdministration $administration, World $world) => $administration->moveTab($world->chess, 'forum', TabMove::Up, 0), 'This module shows no tab in the space.'];
        yield 'the permission of another module' => [static fn (SpaceAdministration $administration, World $world) => $administration->giveRoles($world->chess, 'forum', ['forum.post' => [], 'calendar.manage' => ['member']], 0), 'The module "forum" has no such permission.'];
    }

    public function testAValueEqualToTheDefaultIsNotKept(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];
        $administration->configure($chess, 'forum', ['posts_per_page' => '50', 'open' => '0', 'motto' => 'Play'], 0);
        self::assertSame(['posts_per_page' => 50, 'open' => false], $this->settings());
        $administration->configure($chess, 'forum', ['posts_per_page' => '20'], 1);
        self::assertSame(['open' => false], $this->settings());
        $administration->resetSettings($chess, 'forum', 2);
        self::assertSame([], $this->settings());
    }

    public function testOneRefusedSettingSavesNone(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];
        $this->refused(InvalidSetting::class, static fn () => $administration->configure($chess, 'forum', ['open' => false, 'posts_per_page' => 4], 0));
        $this->refused(InvalidSetting::class, static fn () => $administration->configure($chess, 'forum', ['open' => false, 'none' => 4], 0));
        self::assertSame(0, $this->world->store->saves);
    }

    public function testTheRolesOfPermissions(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];
        $administration->giveRoles($chess, 'forum', ['forum.read' => ['visitor', 'member'], 'forum.post' => ['member', 'organizer'], 'forum.close_topic' => ['organizer']], 0);
        self::assertSame(['forum.post' => ['member', 'organizer'], 'forum.close_topic' => ['organizer']], $this->world->state()->roles);

        // The same in another order changes nothing; fewer or more does.
        $administration->giveRoles($chess, 'forum', ['forum.post' => ['organizer', 'member']], 2);
        self::assertSame(2, $this->world->state()->version);
        $administration->giveRoles($chess, 'forum', ['forum.close_topic' => ['organizer', 'member']], 2);
        $administration->giveRoles($chess, 'forum', ['forum.close_topic' => ['member']], 3);
        self::assertSame(['member'], $this->world->state()->roles['forum.close_topic']);

        // Those of the module, chosen again, are not kept.
        $administration->giveRoles($chess, 'forum', ['forum.close_topic' => [], 'forum.post' => ['member']], 4);
        self::assertSame([], $this->world->state()->roles);
        $administration->giveRoles($chess, 'forum', ['forum.read' => [], 'forum.post' => []], 6);
        self::assertSame(['forum.read' => [], 'forum.post' => []], $this->world->state()->roles);
        $administration->resetRoles($chess, 'forum', 8);
        self::assertSame([], $this->world->state()->roles);
        $this->refused(InvalidSpace::class, static fn () => $administration->giveRoles($chess, 'forum', ['forum.post' => ['Not a role']], 10));
    }

    /**
     * Someone else changes the space between two permissions of one form: what they did stays.
     *
     * @param Closure(SpaceAdministration, World, int): void $change
     */
    #[DataProvider('rolesInSeveralSaves')]
    public function testAChangeBetweenTwoPermissionsStopsTheRest(Closure $change): void
    {
        $chess = $this->world->chess;
        $this->world->spaces->setRoles($chess, 'forum.post', ['organizer']);
        $this->world->spaces->setRoles($chess, 'forum.read', ['organizer']);
        $this->world->store->meanwhile = static function (WatchedStore $store) use ($chess): void {
            new Spaces(new World()->spaces->registry(), $store)->setRoles($chess, 'forum.read', ['visitor']);
        };

        $this->refused(ConcurrentModification::class, fn () => $change($this->world->administration, $this->world, 2));
        self::assertSame(['visitor'], $this->world->state()->roles['forum.read']);
        self::assertSame(4, $this->world->state()->version);
    }

    /**
     * @return iterable<string, array{Closure(SpaceAdministration, World, int): void}>
     */
    public static function rolesInSeveralSaves(): iterable
    {
        yield 'given' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->giveRoles($world->chess, 'forum', ['forum.post' => [], 'forum.read' => []], $version)];
        yield 'back to the default' => [static fn (SpaceAdministration $administration, World $world, int $version) => $administration->resetRoles($world->chess, 'forum', $version)];
    }

    public function testTheTabsMoveOnePlace(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];

        foreach (['forum', 'calendar', 'gallery', 'wiki'] as $module) {
            $this->world->spaces->enable($chess, $module);
        }

        // The first does not go up, nor the last down.
        $administration->moveTab($chess, 'forum', TabMove::Up, 4);
        $administration->moveTab($chess, 'wiki', TabMove::Down, 4);
        self::assertSame(4, $this->world->state()->version);

        $administration->moveTab($chess, 'gallery', TabMove::Up, 4);
        self::assertSame(['forum', 'gallery', 'calendar', 'wiki'], $this->tabs());
        $administration->moveTab($chess, 'forum', TabMove::Down, 5);
        self::assertSame(['gallery', 'forum', 'calendar', 'wiki'], $this->tabs());
        $administration->resetTabs($chess, 6);
        self::assertSame(['forum', 'calendar', 'gallery', 'wiki'], $this->tabs());
        self::assertSame([], $this->world->state()->tabOrder);
    }

    public function testATabPassesOverThoseTurnedOff(): void
    {
        [$administration, $chess] = [$this->world->administration, $this->world->chess];

        foreach (['forum', 'calendar', 'gallery'] as $module) {
            $this->world->spaces->enable($chess, $module);
        }

        $this->world->spaces->disable($chess, 'calendar');
        $administration->moveTab($chess, 'gallery', TabMove::Up, 4);
        self::assertSame(['gallery', 'forum'], $this->tabs());
        // The module turned off keeps its place, and that of another kind of space has none.
        self::assertSame(['gallery', 'calendar', 'forum', 'wiki'], $this->world->state()->tabOrder);
    }

    public function testAModuleRemovedFromTheApplicationLeavesTheOrder(): void
    {
        $chess = $this->world->chess;
        $this->world->spaces->enable($chess, 'forum');
        $this->world->spaces->enable($chess, 'gallery');
        $this->world->store->save($this->world->state()->withTabOrder(['removed', 'lessons', 'gallery'])->withVersion(3), 2);
        $this->world->memory->reset();
        $this->world->administration->moveTab($chess, 'gallery', TabMove::Down, 3);
        self::assertSame(['forum', 'gallery', 'calendar', 'wiki'], $this->world->state()->tabOrder);
    }

    public function testTheModuleNamed(): void
    {
        self::assertSame('forum', $this->world->administration->module($this->world->chess, 'forum')->name);
    }

    /**
     * @return list<string>
     */
    private function tabs(): array
    {
        return array_map(static fn (SpaceTab $tab): string => $tab->module, $this->world->spaces->view($this->world->chess)->tabs());
    }

    /**
     * @phpstan-impure
     *
     * @return array<string, bool|int|string>|null what the space keeps for the forum
     */
    private function settings(): ?array
    {
        return $this->world->state()->module('forum')?->settings;
    }

    /**
     * @param class-string<SpacesExceptionInterface> $exception
     * @param Closure(): void                        $change
     */
    private function refused(string $exception, Closure $change, string $message = ''): void
    {
        try {
            $change();
        } catch (SpacesExceptionInterface $spacesException) {
            self::assertInstanceOf($exception, $spacesException);
            self::assertStringContainsString($message, $spacesException->getMessage());

            return;
        }

        self::fail('The change was not refused.');
    }
}
