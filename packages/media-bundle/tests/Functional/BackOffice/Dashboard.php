<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Functional\BackOffice;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Override;
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaAdmin;

/**
 * The back office of the tests: its menu links to the explorer, and to the explorer opened on a collection.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class Dashboard extends AbstractDashboardController
{
    #[Override]
    public function configureMenuItems(): iterable
    {
        yield MediaAdmin::menuItem();
        yield MediaAdmin::menuItem('Covers', 'fa fa-image', 'covers');
    }
}
