<?php

declare(strict_types=1);

namespace Phil\FeatureFlagsBundle\Tests\Functional\BackOffice;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Override;
use Phil\FeatureFlagsBundle\Infrastructure\EasyAdmin\FeatureFlagsAdmin;

/**
 * The back office of the tests: its menu holds the link to the flags.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class Dashboard extends AbstractDashboardController
{
    #[Override]
    public function configureMenuItems(): iterable
    {
        yield FeatureFlagsAdmin::menuItem();
    }
}
