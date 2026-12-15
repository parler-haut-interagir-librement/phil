<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Functional\BackOffice;

use Override;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedCsrfTokens;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An EasyAdmin back office as small as the page of the queues needs: FrameworkBundle with two Messenger transports of
 * Doctrine, one of them the failure transport — kept in an SQLite file, since the kernel resets an in-memory transport
 * between two requests —; SecurityBundle with an open firewall; TwigBundle with the Twig components and extras
 * EasyAdmin's layout uses; DoctrineBundle; EasyAdmin with the dashboard `Dashboard` under `/admin`; and the
 * bundle. Its own routes of the queues are not imported. The roles come from `X-Roles`, and the CSRF token is fixed.
 *
 * In the environment `plain`, the same application has no EasyAdmin, and imports the bundle's routes under
 * `/admin/queues`.
 */
final class BackOfficeKernel extends Kernel
{
    use MicroKernelTrait;

    /** The environment without EasyAdmin. */
    public const string PLAIN = 'plain';

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getShareDir(): string
    {
        return $this->root().'/share';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-monitoring-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'cache' => ['app' => 'cache.adapter.array'],
            'messenger' => [
                'failure_transport' => 'failed',
                'transports' => ['async' => 'doctrine://default?queue_name=async', 'failed' => 'doctrine://default?queue_name=failed'],
            ],
        ]);
        $container->extension('security', [
            'firewalls' => ['main' => ['security' => false]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);

        if (self::PLAIN !== $this->environment) {
            $container->extension('twig_component', ['anonymous_template_directory' => 'components']);
        }

        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/queues.sqlite'], 'orm' => []]);
        $container->extension('phil_monitoring', [
            'queues' => ['role' => 'ROLE_OPS'],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('security.authorization_checker', BackOfficeChecker::class)->autowire()->public();
        $services->set('security.csrf.token_manager', FixedCsrfTokens::class)->public();

        if (self::PLAIN !== $this->environment) {
            $services->set(Dashboard::class)->autowire()->autoconfigure();
        }

        $services->alias('test.transport.failed', 'messenger.transport.failed')->public();
        $services->alias('test.transport.async', 'messenger.transport.async')->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        if (self::PLAIN === $this->environment) {
            $routes->import('@PhilMonitoringBundle/config/routes/queues.php')->prefix('/admin/queues');

            return;
        }

        $routes->import('.', 'easyadmin.routes');
    }
}
