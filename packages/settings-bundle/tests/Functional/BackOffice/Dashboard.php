<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Tests\Functional\BackOffice;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Override;
use Phil\SettingsBundle\Infrastructure\EasyAdmin\SettingsAdmin;

/**
 * The back office of the tests: its menu holds the link to the site's settings.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class Dashboard extends AbstractDashboardController
{
    #[Override]
    public function configureMenuItems(): iterable
    {
        yield SettingsAdmin::menuItem();
    }
}
