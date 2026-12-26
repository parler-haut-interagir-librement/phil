<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, and DoctrineBundle with the ORM on a SQLite file. The
 * environment `full` adds Twig, the translator, a firewall with the voter of the documentation, the privacy requests
 * and a key for the private feeds. The clock stands still.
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
        return self::root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return self::root().'/log';
    }

    public static function root(): string
    {
        return sys_get_temp_dir().'/phil-podcast-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * Creates the tables again from the mapping the bundles give to the ORM.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $full = 'full' === $this->environment;
        QueryCountingMiddleware::register($container);
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'session' => $full ? ['storage_factory_id' => 'session.storage.factory.mock_file'] : false,
            'translator' => $full ? ['fallbacks' => ['en']] : false,
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/podcast-'.$this->environment.'.sqlite'], 'orm' => []]);

        $podcast = ['audio' => ['directory' => self::root().'/audio']];

        if ($full) {
            $podcast += ['per_page' => 2, 'private_feeds' => ['keys' => [World::KEY]]];
            $container->extension('twig', ['strict_variables' => true]);
            $container->extension('security', [
                'providers' => ['members' => ['memory' => ['users' => ['ada' => ['password' => 'unused', 'roles' => ['ROLE_SUBSCRIBER']], 'bob' => ['password' => 'unused', 'roles' => ['ROLE_USER']]]]]],
                'firewalls' => ['main' => ['provider' => 'members', 'http_basic' => null]],
            ]);
        }

        $container->extension('phil_podcast', $podcast);
        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args([World::NOW])->public();

        if ($full) {
            $services->set(SubscriberVoter::class)->tag('security.voter');
        }

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilPodcastBundle/config/routes.php')->prefix('/podcasts');
    }
}
