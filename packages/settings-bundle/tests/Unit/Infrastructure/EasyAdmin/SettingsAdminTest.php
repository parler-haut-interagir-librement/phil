<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Tests\Unit\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\SettingsBundle\Infrastructure\EasyAdmin\SettingsAdmin;
use Phil\SettingsBundle\Infrastructure\Http\Routes;
use Phil\SettingsBundle\Infrastructure\Http\SettingsController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

#[CoversClass(SettingsAdmin::class)]
final class SettingsAdminTest extends TestCase
{
    public function testTheMenuItemLinksToTheSiteSettingsOfTheController(): void
    {
        $item = SettingsAdmin::menuItem()->getAsDto();

        self::assertEquals(new TranslatableMessage('phil_settings.title.site', [], 'phil_settings'), $item->getLabel());
        self::assertSame('fa fa-sliders', $item->getIcon());
        self::assertSame(SettingsController::class, $item->getRouteParameters()[EA::CRUD_CONTROLLER_FQCN] ?? null);
        self::assertSame('site', $item->getRouteParameters()[EA::CRUD_ACTION] ?? null);

        $named = SettingsAdmin::menuItem('Settings', null)->getAsDto();
        self::assertSame('Settings', $named->getLabel());
        self::assertNull($named->getIcon());

        self::assertEquals([SettingsAdmin::menuItem()], SettingsAdmin::menuItems());
    }

    public function testOutsideADashboardTheBundlesRouteIsUsed(): void
    {
        $request = new Request();
        $request->attributes->set(SettingsAdmin::CONTEXT_ATTRIBUTE, new stdClass());

        self::assertNull(SettingsAdmin::dashboardRoute($request), 'only an admin context names a dashboard');
        self::assertSame(Routes::SITE, SettingsAdmin::siteRoute($request));
    }

    public function testOnADashboardItsRouteIsUsed(): void
    {
        $context = self::createStub(AdminContextInterface::class);
        $context->method('getDashboardRouteName')->willReturn('back_office');
        $request = new Request();
        $request->attributes->set(SettingsAdmin::CONTEXT_ATTRIBUTE, $context);

        self::assertSame('back_office', SettingsAdmin::dashboardRoute($request));
        self::assertSame('back_office_settings_site', SettingsAdmin::siteRoute($request));
    }
}
