<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Registrations;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use Phil\UploadScan\Contract\Scanner;
use Phil\UploadScan\FakeScanner;
use Phil\UploadScan\ScanPolicy;
use Phil\UxKitBundle\PhilUxKitBundle;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An application as small as the bundle needs. `bare` has FrameworkBundle and Doctrine alone, `two_managers` the same
 * with an entity manager and a connection of their own for the speakers, and `test` everything: the pages, Messenger,
 * the Mailer, the profiles of phil/profiles-bundle, the requests of phil/privacy-bundle. `browser` is `test` for the
 * pages of the browser suite, and `without_csrf` is `test` without the CSRF protection.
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
        return sys_get_temp_dir().'/phil-speakers-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * Creates the tables again from the mappings the bundles give to the ORM, and removes the files of the slides and
     * the counts of the limits.
     */
    public function resetDatabase(): void
    {
        new Filesystem()->remove([self::root().'/slides-'.$this->environment, self::root().'/pools-'.$this->environment]);
        $registry = $this->getContainer()->get('doctrine');
        \assert($registry instanceof ManagerRegistry);

        foreach ($registry->getManagers() as $entityManager) {
            \assert($entityManager instanceof EntityManagerInterface);
            $tool = new SchemaTool($entityManager);
            $tool->dropDatabase();
            $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        }
    }

    private function hasEverything(): bool
    {
        return \in_array($this->environment, ['test', 'browser', 'without_csrf'], true);
    }

    /**
     * The templates of the recipes the bundle names, where the manifests of the kit copy them.
     */
    private function installRecipes(): string
    {
        $templates = self::root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);
        $package = json_decode((string) file_get_contents(\dirname(__DIR__, 3).'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($package) && \is_array($package['extra']) && \is_array($package['extra']['phil-ux-kit']) && \is_array($package['extra']['phil-ux-kit']['recipes']));

        foreach (array_filter($package['extra']['phil-ux-kit']['recipes'], is_string(...)) as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
        }

        return $templates;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $full = $this->hasEverything();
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
            'session' => $full ? ['storage_factory_id' => 'browser' === $this->environment ? 'session.storage.factory.native' : 'session.storage.factory.mock_file'] : false,
            'translator' => $full ? ['fallbacks' => ['en']] : false,
            'csrf_protection' => $full && 'without_csrf' !== $this->environment,
            'assets' => $full,
            'cache' => ['directory' => self::root().'/pools-'.$this->environment],
            'mailer' => $full ? ['dsn' => 'null://null', 'envelope' => ['sender' => 'team@example.org']] : false,
            'scheduler' => ['enabled' => $full],
            'messenger' => $full ? ['transports' => ['async' => 'in-memory://?serialize=true'], 'routing' => ['Phil\SpeakersBundle\Application\Message\*' => 'async']] : false,
        ]);

        QueryCountingMiddleware::register($container);
        $database = static fn (string $name): array => ['driver' => 'pdo_sqlite', 'path' => self::root().'/'.$name.'.sqlite'];
        $container->extension('doctrine', 'two_managers' === $this->environment
            ? ['dbal' => ['default_connection' => 'default', 'connections' => ['default' => $database('default'), 'people' => $database('people')]], 'orm' => ['default_entity_manager' => 'default', 'entity_managers' => ['default' => ['connection' => 'default'], 'people' => ['connection' => 'people']]]]
            : ['dbal' => $database($this->environment), 'orm' => []]);

        $services = $container->services();
        $speakers = ['slides' => ['directory' => self::root().'/slides-'.$this->environment]];
        $keys = ['links' => ['keys' => [World::KEY], 'page' => ('browser' === $this->environment ? 'http://localhost:9234' : 'http://localhost').'/speakers/space'], 'feedback' => ['key' => World::KEY]];

        if ($full) {
            $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
            $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
            $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
            $user = ['password' => 'unused', 'roles' => ['ROLE_USER']];
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers' => ['people' => ['memory' => ['users' => ['zoe' => $user, 'ben' => $user]]]],
                'firewalls' => ['main' => ['provider' => 'people', 'http_basic' => null]],
            ]);
            $services->set(Registrations::class)->public()->property('people', [inline_service(Attendee::class)->args(['zoe', 'Zoé Roy', 'zoe@example.org', 'fr']), inline_service(Attendee::class)->args(['ben', 'Ben Lee', 'ben@example.org'])]);
            $services->set(Scanner::class, FakeScanner::class)->public();
            $services->set('app.inspector', UploadScanInspector::class)->args([service(Scanner::class), inline_service(ScanPolicy::class)]);
            $speakers['slides']['inspector'] = 'app.inspector';
            $speakers['slides']['max_bytes'] = 1048576;
            $speakers += $keys + ['attendees' => Registrations::class, 'mailer' => ['from' => 'The team <team@example.org>']];
        } elseif ('two_managers' === $this->environment) {
            $speakers += $keys + ['entity_manager' => 'people', 'connection' => 'people'];
        }

        $container->extension('phil_speakers', $speakers);
        $services->set('logger', NullLogger::class);

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->hasEverything()) {
            $routes->import('@PhilSpeakersBundle/config/routes.php')->prefix('/speakers');
        }
    }
}
