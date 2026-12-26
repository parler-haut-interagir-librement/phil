<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\FollowBundle\Application\Contract\FollowApproval;
use Phil\FollowBundle\Application\OpenAccess;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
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
 * DoctrineBundle with the ORM on a SQLite file, and the pages under /lists with a directory and a feed. The environment
 * `full` adds the blocks, the follows and the privacy requests, `bob` approving who follows him.
 */
final class TestKernel extends Kernel implements FollowApproval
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

    #[Override]
    public function approverOf(SubjectReference $subject, string $follower): ?string
    {
        return 'member:bob' === $subject->key() ? 'bob' : null;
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
        return sys_get_temp_dir().'/phil-user-lists-bundle-test/'.hash('xxh128', __DIR__);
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

        $lists = ['pages' => ['directory' => People::class, 'feed' => People::class, 'per_page' => 2]];

        if ('full' === $this->environment) {
            $container->extension('phil_notifications', ['store' => 'memory', 'message_bus' => null, 'current_recipient' => Nobody::class]);
            $container->extension('phil_follow', ['access' => OpenAccess::class, 'approval' => 'kernel']);
            $lists['membership'] = ['rules' => ['default', 'followed'], 'followed_members' => FollowedMembers::class];
            $container->services()->set(FollowedMembers::class)->autowire();
            $container->services()->set(Nobody::class);
        }

        $container->extension('phil_user_lists', $lists);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(People::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilUserListsBundle/config/routes.php')->prefix('/lists');
    }
}
