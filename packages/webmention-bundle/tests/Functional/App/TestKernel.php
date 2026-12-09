<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\SafeHttp\SafeHttpClient;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as the bundle needs: FrameworkBundle with a router, DoctrineBundle with the ORM on a SQLite
 * file of the kernel's own, a clock the tests move, the bundle with its endpoint under /webmention for the pages of
 * `localhost`, a page at /post, and the bundle's client answered by OtherSites.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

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
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    /**
     * Creates the tables again from the schema the ORM generates, which the bundle's listener completes.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $connection = $entityManager->getConnection();

        foreach ($connection->createSchemaManager()->introspectTableNames() as $table) {
            $connection->executeStatement('DROP TABLE '.$table->toString());
        }

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata([])->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function connection(): Connection
    {
        $connection = $this->getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-webmention-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/webmention.sqlite'], 'orm' => []]);
        $container->extension('phil_webmention', ['hosts' => ['localhost'], 'trusted_sources' => ['friend.example']]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args(['2026-12-05 10:00:00 UTC'])->public();
        // FrameworkBundle names the clock by its interface when symfony/clock is installed for production; the bundle
        // requires only the interface, which the application's clock fulfils.
        $services->alias(ClockInterface::class, 'clock');
        $services->set(PageController::class)->tag('controller.service_arguments');
        $services->set('test.other_sites', MockHttpClient::class)->args([OtherSites::respond(...)]);
        $services->set('phil_webmention.http_client', SafeHttpClient::class)
            ->args([new Reference('test.other_sites'), new Reference('phil_webmention.limits'), Web::RESOLVE]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/webmention');
        $routes->add('post', '/post')->controller(PageController::class)->methods(['GET']);
    }
}
