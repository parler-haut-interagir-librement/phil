<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ClassifiedsBundle\Application\Contract\SuspendedMembers;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Community;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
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
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle with the ORM on a SQLite file, Twig,
 * phil/media-bundle with its files in a temporary directory and its URLs under /media, and pages that include the
 * templates of the bundle. The environment `full` adds the calendar and the privacy requests. The clock stands still.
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

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-classifieds-bundle-test/'.hash('xxh128', __DIR__);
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
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/classifieds-'.$this->environment.'.sqlite'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_media', ['storage_dir' => $this->root().'/files-'.$this->environment]);
        $container->extension('phil_classifieds', [
            'categories' => [
                'games' => ['label' => 'Board games', 'fields' => [
                    'condition' => ['type' => 'choice', 'label' => 'Condition', 'required' => true, 'choices' => ['new' => 'New', 'used' => 'Used']],
                    'players' => ['type' => 'number', 'label' => 'Players', 'min' => 1, 'max' => 12],
                ]],
                'toys' => ['label' => 'Toys', 'notice' => ['links' => ['en' => 'https://recalls.example/en', 'fr' => 'https://recalls.example/fr']]],
            ],
            'meeting_places' => [
                'station' => ['label' => 'Police station', 'address' => '1 Main Street', 'neutral_zone' => true, 'note' => 'Open day and night', 'link' => 'https://city.example/zone'],
                'library' => ['label' => 'Library', 'address' => '2 Main Street'],
            ],
        ]);

        if ('full' === $this->environment) {
            $container->extension('phil_calendar', ['default_timezone' => 'America/Toronto']);
        }

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args([World::NOW])->public();
        $services->set(Community::class)->public();
        $services->set(AdPages::class)->autowire()->tag('controller.service_arguments');

        foreach ([BlockList::class, MemberAges::class, SuspendedMembers::class] as $port) {
            $services->alias($port, Community::class);
        }

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilMediaBundle/config/routes.php')->prefix('/media');
        $routes->add('ads', '/ads')->controller([AdPages::class, 'list']);
        $routes->add('ad', '/ads/{id}')->controller([AdPages::class, 'show']);
    }
}
