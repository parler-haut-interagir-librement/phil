<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;

trait NeedsAKernel
{
    /**
     * With the bundle installed on its own, FrameworkBundle registers no dispatcher, a package installed for development
     * only: these tests run from an application, such as the monorepo.
     */
    private static function skipWithoutAKernel(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }
    }
}
