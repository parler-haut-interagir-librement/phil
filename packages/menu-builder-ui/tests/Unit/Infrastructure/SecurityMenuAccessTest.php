<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Infrastructure\Security\SecurityMenuAccess;
use Phil\MenuBuilderUi\Tests\Unit\MemoryOutlines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[CoversClass(SecurityMenuAccess::class)]
final class SecurityMenuAccessTest extends TestCase
{
    public function testTheAttributeIsAskedOnTheMenu(): void
    {
        $menu = new StoredMenu('main', 'Main', new MemoryOutlines(), new OutlineItems(new Destinations()));
        $security = self::createStub(AuthorizationCheckerInterface::class);
        $security->method('isGranted')->willReturnMap([['ROLE_ADMIN', $menu, null, true], ['MENU_EDIT', $menu, null, false]]);

        self::assertTrue(new SecurityMenuAccess($security)->canEdit($menu));
        self::assertFalse(new SecurityMenuAccess($security, 'MENU_EDIT')->canEdit($menu));
        self::assertFalse(new SecurityMenuAccess()->canEdit($menu));
    }
}
