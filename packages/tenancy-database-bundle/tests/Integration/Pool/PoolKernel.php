<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration\Pool;

use Override;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\MemoryPlacements;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The application each process of the pool boots: FrameworkBundle with the default Messenger bus, DoctrineBundle on
 * one SQLite file every process shares, and both tenancy bundles, every tenant in the shared database. The file is
 * the one of {@see self::DATABASE_VARIABLE}.
 */
final class PoolKernel extends Kernel
{
    use MicroKernelTrait;

    public const string DATABASE_VARIABLE = 'PHIL_TENANCY_DATABASE_POOL_FILE';

    /**
     * The value of `PDO::ATTR_TIMEOUT`, the seconds pdo_sqlite waits for a lock, named here so that the package does
     * not ask for ext-pdo for its tests alone.
     */
    private const int PDO_TIMEOUT_ATTRIBUTE = 2;

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->varDir().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->varDir().'/log';
    }

    public static function database(): string
    {
        $file = $_SERVER[self::DATABASE_VARIABLE] ?? getenv(self::DATABASE_VARIABLE);
        \assert(\is_string($file) && '' !== $file);

        return $file;
    }

    /**
     * Beside the kernel, out of a `config/` directory, where the kernel would write its configuration reference.
     */
    private function getBundlesPath(): string
    {
        return \dirname(__DIR__).'/App/bundles.php';
    }

    private function varDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-database-bundle-pool/'.hash('xxh128', __DIR__.self::database()).'/'.$this->environment;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            // The tenant middleware and the rollback are on the bus through their #[AsMessageMiddleware], not listed.
            'messenger' => ['transports' => ['async' => 'in-memory://'], 'routing' => [RecordWrite::class => 'async']],
        ]);

        $container->extension('doctrine', [
            // A process that waits for the lock of another gives up after two seconds: a transaction left open by the
            // previous message of the other process then shows as a failure, not as a test that hangs.
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => self::database(), 'options' => [self::PDO_TIMEOUT_ATTRIBUTE => 2]],
            'orm' => ['mappings' => []],
        ]);

        $services = $container->services();
        $services->defaults()->autowire();
        $services->set('logger', NullLogger::class);
        $services->set(MemoryPlacements::class);
        $services->set(RecordWriteHandler::class)->tag('messenger.message_handler');

        $container->extension('phil_tenancy', []);
        $container->extension('phil_tenancy_database', ['placement' => MemoryPlacements::class, 'availability' => 'cache']);
    }
}
