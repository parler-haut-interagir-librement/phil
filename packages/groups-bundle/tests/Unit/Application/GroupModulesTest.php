<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use Phil\GroupsBundle\Application\GroupModules;
use Phil\Spaces\Tab;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupModules::class)]
final class GroupModulesTest extends TestCase
{
    public function testTheMeetingsModule(): void
    {
        $module = GroupModules::meetings();

        self::assertSame(['meetings', 'Meetings', ['group'], [], null], [$module->name, $module->label, $module->kinds, $module->requires, $module->tab]);
        self::assertSame(['organizer', 'co_organizer'], $module->permissions[GroupModules::MANAGE_MEETINGS]->defaultRoles);
        self::assertSame(['organizer'], $module->permissions[GroupModules::ATTENDANCE]->defaultRoles);
        self::assertCount(2, $module->permissions);
    }

    public function testTheMeetingsModuleTakesATab(): void
    {
        $tab = new Tab('group_meetings', 'Meetings');

        self::assertSame($tab, GroupModules::meetings($tab)->tab);
    }
}
