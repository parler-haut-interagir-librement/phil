<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\SecondLevelCache;

use Override;
use Phil\TenancyBundle\Infrastructure\Doctrine\ActiveTenantFilter;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The second-level cache of Doctrine on two entity managers, in a pool built on `cache.app`, which the bundle scopes to
 * the active tenant.
 */
final class SecondLevelCacheKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    private function getBundlesPath(): string
    {
        return __DIR__.'/bundles.php';
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/second-level-cache/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/second-level-cache/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'cache' => ['app' => 'cache.adapter.array', 'pools' => ['app.entities' => ['adapter' => 'cache.app']]],
        ]);

        $manager = [
            'connection' => 'default',
            'mappings' => ['App' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Entity', 'prefix' => __NAMESPACE__.'\Entity']],
            'filters' => [ActiveTenantFilter::NAME => ['class' => ActiveTenantFilter::class, 'enabled' => true]],
            'second_level_cache' => ['enabled' => true, 'region_cache_driver' => ['type' => 'pool', 'pool' => 'app.entities']],
        ];
        $container->extension('doctrine', [
            'dbal' => ['connections' => ['default' => ['driver' => 'pdo_sqlite', 'memory' => true]]],
            'orm' => ['entity_managers' => ['default' => $manager, 'reports' => $manager]],
        ]);
        $container->extension('phil_tenancy', []);
        $container->services()->set('logger', NullLogger::class);
    }
}
