<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Functional\BackOffice;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Override;
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;

/**
 * The back office of the tests: its menu holds the link to the page of the queues.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class Dashboard extends AbstractDashboardController
{
    #[Override]
    public function configureMenuItems(): iterable
    {
        yield MonitoringAdmin::menuItem();
    }
}
