<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Availability\Contract\HolidaySource;
use Phil\AvailabilityBundle\Domain\Event\AbsenceChanged;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRecorded;
use Phil\AvailabilityBundle\Domain\Event\AbsenceRemoved;
use Phil\AvailabilityBundle\Domain\Event\HolidayFeedFailed;
use Phil\AvailabilityBundle\Domain\Event\ReservationsOverlapped;
use Phil\UxKitBundle\PhilUxKitBundle;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the pages need: one feed of holidays, and the accounts `ana`, `bob`, `nobody`, who is no
 * resource, and `boss`, who manages. Its tables are on a SQLite file, or, in the environments `mysql`, `mariadb` and
 * `postgresql`, on the server the shell names.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** The variable of the server's URL, by environment. */
    public const array SERVERS = ['mysql' => 'PHIL_TEST_MYSQL_URL', 'mariadb' => 'PHIL_TEST_MARIADB_URL', 'postgresql' => 'PHIL_TEST_POSTGRESQL_URL'];

    public const string NOW = '2027-03-01T12:00:00-05:00';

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
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function root(): string
    {
        // Two processes of a parallel run never share a file.
        return sys_get_temp_dir().'/phil-availability-bundle-test/'.hash('xxh128', __DIR__).getenv('TEST_TOKEN');
    }

    /**
     * The templates of the recipes, where the manifests of the kit copy them.
     */
    private function installRecipes(): string
    {
        $templates = $this->root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);

        foreach (['error-summary', 'skip-link', 'table'] as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
        }

        return $templates;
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
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'translator' => ['fallbacks' => ['en']],
            'csrf_protection' => true,
            'form' => true,
            'validation' => true,
            'messenger' => true,
            'assets' => true,
        ]);
        $server = self::SERVERS[$this->environment] ?? null;
        $container->extension('doctrine', ['dbal' => null === $server ? ['driver' => 'pdo_sqlite', 'path' => $this->root().'/availability.sqlite'] : ['url' => '%env('.$server.')%'], 'orm' => []]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);

        $user = ['password' => 'unused', 'roles' => ['ROLE_USER']];
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => ['ana' => $user, 'bob' => $user, 'nobody' => $user, 'boss' => ['password' => 'unused', 'roles' => ['ROLE_AVAILABILITY_MANAGER']]]]]],
            'firewalls' => ['main' => ['provider' => 'people', 'http_basic' => null]],
        ]);
        $container->extension('phil_availability', ['holidays' => ['feeds' => ['quebec' => ['label' => 'Québec', 'address' => 'https://calendar.example/private-secret.ics']]]]);

        $services = $container->services();
        $services->set(NoFeed::class)->public();
        $services->alias(HolidaySource::class, NoFeed::class);
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args([self::NOW])->public();
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $recorder = $services->set(RecordedEvents::class)->public();

        foreach ([AbsenceRecorded::class, AbsenceChanged::class, AbsenceRemoved::class, ReservationsOverlapped::class, HolidayFeedFailed::class] as $event) {
            $recorder->tag('kernel.event_listener', ['event' => $event, 'method' => '__invoke']);
        }

        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilAvailabilityBundle/config/routes.php')->prefix('/absences');
    }
}
