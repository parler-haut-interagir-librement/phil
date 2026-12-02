<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Permission;
use Phil\Spaces\Tab;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

#[CoversClass(Permission::class)]
#[CoversClass(Tab::class)]
#[CoversClass(InvalidModule::class)]
final class PermissionAndTabTest extends TestCase
{
    public function testAPermissionKnowsItsModuleAndItsDefaultRoles(): void
    {
        $permission = new Permission('forum.post', ['member', 'organizer', 'member']);

        self::assertSame('forum.post', $permission->name);
        self::assertSame('forum', $permission->module);
        self::assertSame(['member', 'organizer'], $permission->defaultRoles);
        self::assertSame([], new Permission('forum.read')->defaultRoles);
    }

    public function testAPermissionNamesAtMostThirtyTwoRoles(): void
    {
        $roles = array_map(static fn (int $i): string => 'r'.$i, range(1, 32));
        self::assertCount(32, new Permission('forum.post', $roles)->defaultRoles);

        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The permission "forum.post" names more than 32 roles.');

        new Permission('forum.post', [...$roles, 'r33']);
    }

    public function testAPermissionChecksItsRoles(): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The role "Member" is refused');

        new Permission('forum.post', ['Member']);
    }

    public function testAPermissionChecksItsName(): void
    {
        $this->expectException(InvalidModule::class);

        new Permission('forum');
    }

    public function testATabHasARouteALabelAndNeighbours(): void
    {
        $tab = new Tab('space_forum', 'Forum', ['members', 'members'], ['courses']);

        self::assertSame('space_forum', $tab->route);
        self::assertSame('Forum', $tab->label);
        self::assertSame(['members'], $tab->before);
        self::assertSame(['courses'], $tab->after);
        self::assertSame([], new Tab('r', 'l')->before);
        self::assertSame([], new Tab('r', 'l')->after);
    }

    public function testATabIsPlacedAgainstAtMostSixteenModulesOnEachSide(): void
    {
        $modules = array_map(static fn (int $i): string => 'm'.$i, range(1, 16));
        self::assertCount(16, new Tab('r', 'l', $modules)->before);
        self::assertCount(16, new Tab('r', 'l', after: $modules)->after);

        foreach ([[[...$modules, 'm17'], []], [[], [...$modules, 'm17']]] as [$before, $after]) {
            try {
                new Tab('r', 'l', $before, $after);
                self::fail('Too many neighbours were accepted.');
            } catch (InvalidModule $exception) {
                self::assertSame('A tab is placed against at most 16 modules on each side.', $exception->getMessage());
            }
        }
    }

    public function testATabIsNeverBothBeforeAndAfterAModule(): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The tab of the route "r" is both before and after the same module.');

        new Tab('r', 'l', ['a', 'b'], ['b']);
    }

    #[DoesNotPerformAssertions]
    public function testATabChecksItsParts(): void
    {
        foreach ([
            static fn (): Tab => new Tab('bad route', 'l'),
            static fn (): Tab => new Tab('r', ''),
            static fn (): Tab => new Tab('r', 'l', ['Bad']),
            static fn (): Tab => new Tab('r', 'l', after: ['Bad']),
        ] as $build) {
            try {
                $build();
                self::fail('A bad tab was accepted.');
            } catch (InvalidModule) {
            }
        }
    }
}
