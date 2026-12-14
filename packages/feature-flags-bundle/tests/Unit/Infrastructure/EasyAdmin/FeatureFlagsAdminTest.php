<?php

declare(strict_types=1);

namespace Phil\FeatureFlagsBundle\Tests\Unit\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\FeatureFlagsBundle\Infrastructure\EasyAdmin\FeatureFlagsAdmin;
use Phil\FeatureFlagsBundle\Infrastructure\Http\FlagAdminController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(FeatureFlagsAdmin::class)]
final class FeatureFlagsAdminTest extends TestCase
{
    public function testTheMenuItemLinksToTheListOfTheController(): void
    {
        $item = FeatureFlagsAdmin::menuItem()->getAsDto();

        self::assertSame('Feature flags', $item->getLabel());
        self::assertSame('fa fa-toggle-on', $item->getIcon());
        self::assertSame(FlagAdminController::class, $item->getRouteParameters()[EA::CRUD_CONTROLLER_FQCN] ?? null);
        self::assertSame('list', $item->getRouteParameters()[EA::CRUD_ACTION] ?? null);

        $named = FeatureFlagsAdmin::menuItem('Flags', null)->getAsDto();
        self::assertSame('Flags', $named->getLabel());
        self::assertNull($named->getIcon());
    }

    public function testOutsideADashboardTheBundlesRoutesAreUsed(): void
    {
        $request = new Request();
        $request->attributes->set(FeatureFlagsAdmin::CONTEXT_ATTRIBUTE, new stdClass());

        self::assertNull(FeatureFlagsAdmin::dashboardRoute($request), 'only an admin context names a dashboard');
        self::assertSame('phil_feature_flags_admin_toggle', FeatureFlagsAdmin::routes($request)['toggle']);
    }

    public function testOnADashboardItsRoutesAreUsed(): void
    {
        $context = self::createStub(AdminContextInterface::class);
        $context->method('getDashboardRouteName')->willReturn('back_office');
        $request = new Request();
        $request->attributes->set(FeatureFlagsAdmin::CONTEXT_ATTRIBUTE, $context);

        self::assertSame('back_office', FeatureFlagsAdmin::dashboardRoute($request));
        self::assertSame([
            'list' => 'back_office_flags_list',
            'create' => 'back_office_flags_create',
            'show' => 'back_office_flags_show',
            'toggle' => 'back_office_flags_toggle',
            'edit' => 'back_office_flags_edit',
        ], FeatureFlagsAdmin::routes($request));
    }
}
