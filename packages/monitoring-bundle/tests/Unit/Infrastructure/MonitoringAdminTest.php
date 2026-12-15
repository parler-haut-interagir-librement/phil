<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Infrastructure;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;
use Phil\MonitoringBundle\Infrastructure\Http\QueuesController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

#[CoversClass(MonitoringAdmin::class)]
final class MonitoringAdminTest extends TestCase
{
    public function testTheMenuItemOpensThePageOnTheDashboard(): void
    {
        $item = MonitoringAdmin::menuItem()->getAsDto();

        self::assertEquals(new TranslatableMessage('menu.queues', [], 'phil_monitoring'), $item->getLabel());
        self::assertSame('fa fa-layer-group', $item->getIcon());
        self::assertSame(QueuesController::class, $item->getRouteParameters()[EA::CRUD_CONTROLLER_FQCN] ?? null);
        self::assertSame('index', $item->getRouteParameters()[EA::CRUD_ACTION] ?? null);

        $custom = MonitoringAdmin::menuItem('Queues', null)->getAsDto();
        self::assertSame('Queues', $custom->getLabel());
        self::assertNull($custom->getIcon());
    }

    public function testOutsideADashboardTheBundlesRoutesAreUsed(): void
    {
        $request = new Request();
        $request->attributes->set(MonitoringAdmin::CONTEXT_ATTRIBUTE, new stdClass());

        self::assertNull(MonitoringAdmin::dashboardRoute($request), 'only an admin context names a dashboard');
        self::assertSame([
            'index' => 'phil_monitoring_queues',
            'retry' => 'phil_monitoring_queues_retry',
            'remove' => 'phil_monitoring_queues_remove',
        ], MonitoringAdmin::routes($request));
    }

    public function testOnADashboardItsRoutesAreUsed(): void
    {
        $request = self::onDashboard('back_office');

        self::assertSame('back_office', MonitoringAdmin::dashboardRoute($request));
        self::assertSame([
            'index' => 'back_office_queues_index',
            'retry' => 'back_office_queues_retry',
            'remove' => 'back_office_queues_remove',
        ], MonitoringAdmin::routes($request));
    }

    public static function onDashboard(string $route): Request
    {
        $context = self::createStub(AdminContextInterface::class);
        $context->method('getDashboardRouteName')->willReturn($route);
        $request = new Request();
        $request->attributes->set(MonitoringAdmin::CONTEXT_ATTRIBUTE, $context);

        return $request;
    }
}
