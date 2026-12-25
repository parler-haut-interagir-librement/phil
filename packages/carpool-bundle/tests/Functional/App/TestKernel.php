<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CarpoolBundle\Tests\Unit\Fixture\Names;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An application as small as the bundle needs: FrameworkBundle with sessions, CSRF protection, Messenger and Scheduler,
 * DoctrineBundle with the ORM on a SQLite file of the environment's own, SecurityBundle with members in memory and a
 * voter, Twig, the notifications bundle in memory with two of the types of the carpool, the blocks in memory, and the
 * bundle with its daily purge and its pages under /carpool. The clock stands still, but in the environment `browser`.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2027-03-20 12:00:00 UTC';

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
     * Creates the tables again from the mapping the bundle gives to the ORM.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-carpool-bundle-test/'.hash('xxh128', __DIR__);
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
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['fallbacks' => ['en']],
            'messenger' => ['enabled' => true],
            'scheduler' => ['enabled' => true],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/carpool-'.$this->environment.'.sqlite'], 'orm' => []]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['members' => ['memory' => ['users' => array_fill_keys(['ada', 'bob', 'driver', 'eve', 'organiser', 'outsider'], ['password' => 'x', 'roles' => ['ROLE_USER']])]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'members', 'http_basic' => null]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_notifications', ['store' => 'memory', 'current_recipient' => SignedInRecipient::class, 'preferences' => 'config', 'types' => ['carpool.seat_requested' => [], 'carpool.seat_accepted' => []]]);
        $container->extension('phil_carpool', ['directory' => Names::class, 'purge' => ['schedule' => ['enabled' => true]]]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(Names::class);
        $services->set(SignedInRecipient::class)->args([service('security.token_storage')]);
        $services->set(UserBlocksStoreInterface::class, InMemoryUserBlocksStore::class)->public();
        $services->set(EventVoter::class)->tag('security.voter');

        if ('browser' !== $this->environment) {
            $services->set('clock', MockClock::class)->args([self::NOW])->public();
        }

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/carpool');
    }
}
