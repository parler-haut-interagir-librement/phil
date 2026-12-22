<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle with sessions and CSRF protection, DoctrineBundle with
 * the ORM on a SQLite file of the kernel's own, SecurityBundle with members in memory who sign in by a form — the
 * firewall's re-authentication entry point —, Twig, the owners in memory, and the bundle with its pages under
 * /transfers. `admin` may force a transfer.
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

    public function owners(): InMemoryOwnerRegistry
    {
        $owners = $this->getContainer()->get('app.owners');
        \assert($owners instanceof InMemoryOwnerRegistry);

        return $owners;
    }

    /**
     * The sign-in form; the firewall reads the post itself.
     */
    public function loginForm(): Response
    {
        return new Response('<form method="post"><input name="_username"><input name="_password"></form>');
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-ownership-transfer-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        QueryCountingMiddleware::register($container);
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/transfers.sqlite'], 'orm' => []]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['members' => ['memory' => ['users' => [
                'ada' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'bob' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'admin' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => [
                'lazy' => true,
                'provider' => 'members',
                'form_login' => ['login_path' => 'login', 'check_path' => 'login', 'enable_csrf' => false],
            ]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_ownership_transfer', ['owners' => 'app.owners', 'administrators' => ['admin']]);

        $services = $container->services();
        $services->set('app.owners', InMemoryOwnerRegistry::class)->public();
        $services->set('logger', NullLogger::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/transfers');
        $routes->add('login', '/login')->controller('kernel::loginForm');
    }
}
