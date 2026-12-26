<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the pages need: FrameworkBundle, SecurityBundle with members who sign in by HTTP, TwigBundle,
 * DoctrineBundle with the ORM on a SQLite file, and the pages under /lists with a presenter, a directory and a finder;
 * any member adds to the open lists. The environment `full` adds the privacy requests.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const array MEMBERS = ['ada', 'bob', '42', 'ada@example.com'];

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
     * Creates the tables again from the schema the ORM generates, which the listeners of the bundles complete.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $connection = $entityManager->getConnection();

        foreach ($connection->createSchemaManager()->introspectTableNames() as $table) {
            $connection->executeStatement('DROP TABLE '.$table->toString());
        }

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata())->toSql($connection->getDatabasePlatform()) as $sql) {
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
        return sys_get_temp_dir().'/phil-curated-lists-bundle-test/'.hash('xxh128', __DIR__);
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
            'csrf_protection' => true,
            'session' => 'browser' === $this->environment ? ['handler_id' => null, 'save_path' => $this->root().'/sessions'] : ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['members' => ['memory' => ['users' => array_fill_keys(self::MEMBERS, ['password' => 'pass', 'roles' => ['ROLE_USER']])]]],
            'firewalls' => ['main' => ['lazy' => true, 'http_basic' => null]],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/lists-'.$this->environment.'.sqlite'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true]);

        $container->extension('phil_curated_lists', [
            'contribution' => ['policy' => 'any_member'],
            'item_presenter' => Community::class,
            'pages' => ['directory' => Community::class, 'member_finder' => Community::class, 'per_page' => 2],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(Community::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilCuratedListsBundle/config/routes.php')->prefix('/lists');
    }
}
