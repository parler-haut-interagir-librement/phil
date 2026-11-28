<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\DbalBus;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with DBAL and no entity manager, whose default bus lists only the four Doctrine middleware of a DBAL
 * connection, and the tenant middleware nowhere: it comes from its `#[AsMessageMiddleware]`. The order Messenger gives
 * the bus is recorded by {@see RecordBusMiddleware}.
 */
final class DbalBusKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * The middleware the bus configuration lists, in its order.
     */
    public const array DBAL_MIDDLEWARE = [
        'doctrine_dbal_ping_connection',
        'doctrine_dbal_close_connection',
        'doctrine_dbal_open_transaction_logger',
        'doctrine_dbal_transaction',
    ];

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/dbal-bus/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/dbal-bus/log';
    }

    #[Override]
    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RecordBusMiddleware(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    /**
     * Beside the kernel, out of a `config/` directory, where the kernel would write its configuration reference.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/bundles.php';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'messenger' => [
                'buses' => ['messenger.bus.default' => ['middleware' => self::DBAL_MIDDLEWARE]],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
        ]);

        $container->extension('phil_tenancy', [
            'doctrine_filter' => false,
        ]);

        $container->services()->set('logger', NullLogger::class);
    }
}
