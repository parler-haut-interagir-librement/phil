<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Names;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Publisher;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ReferenceConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, and DoctrineBundle with the ORM on a SQLite file. The
 * environment `full` adds Twig with the recipe of the kit, the translator, a firewall with the voter of the
 * documentation, the privacy requests and the scheduled transitions; `checked` and `named` are `full` with a firewall
 * that names its own user checker, the second telling the bundle about it. `browser` is
 * `full` for the pages of the browser suite. The clock stands still.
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
        return sys_get_temp_dir().'/phil-editorial-calendar-bundle-test/'.hash('xxh128', __DIR__);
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

    /**
     * The template of the recipe, where the kit's manifest copies it.
     */
    private function installRecipe(): string
    {
        $templates = self::root().'/templates';
        $kit = array_find([__DIR__.'/../../../../ux-kit-bundle', __DIR__.'/../../../vendor/phil/ux-kit-bundle'], static fn (string $directory): bool => is_file($directory.'/manifest.json')) ?? throw new LogicException('phil/ux-kit-bundle is not installed.');
        new Filesystem()->mirror($kit.'/skip-link/templates/components', $templates.'/components/ui', options: ['override' => true]);

        return $templates;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $full = 'test' !== $this->environment;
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
            'session' => $full ? ['storage_factory_id' => 'browser' === $this->environment ? 'session.storage.factory.native' : 'session.storage.factory.mock_file'] : false,
            'translator' => $full ? ['fallbacks' => ['en']] : false,
            'csrf_protection' => $full,
            'assets' => $full,
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/calendar-'.$this->environment.'.sqlite'], 'orm' => []]);

        $calendar = ['time_zone' => 'America/Toronto', 'feed' => ['domain' => 'site.example']];
        $services = $container->services();

        if ($full) {
            $calendar += ['publisher' => Publisher::class, 'contents' => 'app.names', 'per_page' => 2];
            $services->set(Publisher::class)->public();
            $services->set('app.names', Names::class)->args([[], ['article:one' => '<b>"One"</b>'], ['article:one' => 'javascript:alert(1)', 'article:two' => '/admin/two']]);
            $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
            $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipe()]]);
            $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
            $user = static fn (string $role): array => ['password' => 'unused', 'roles' => [$role]];
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers' => ['staff' => ['memory' => ['users' => ['ada' => $user('ROLE_PUBLISHER'), 'bob' => $user('ROLE_PLANNER'), 'eve' => $user('ROLE_VIEWER'), 'zoe' => $user('ROLE_USER')]]]],
                // Chrome sends the name of the address only once asked for it.
                'access_control' => 'browser' === $this->environment ? [['path' => '^/calendar', 'roles' => 'IS_AUTHENTICATED']] : [],
                'role_hierarchy' => ['ROLE_PUBLISHER' => 'ROLE_PLANNER', 'ROLE_PLANNER' => 'ROLE_VIEWER'],
                'firewalls' => ['main' => ['provider' => 'staff', 'http_basic' => null] + (\in_array($this->environment, ['full', 'browser'], true) ? [] : ['user_checker' => ClosedAccounts::class])],
            ]);
            $services->set(EditorialVoter::class)->args([new ReferenceConfigurator('security.role_hierarchy')])->tag('security.voter');
            $services->set(ClosedAccounts::class);

            if ('named' === $this->environment) {
                $services->alias(UserCheckerInterface::class, ClosedAccounts::class);
            }
        }

        $container->extension('phil_editorial_calendar', $calendar);
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args([World::NOW])->public();

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilEditorialCalendarBundle/config/routes.php')->prefix('/calendar');
    }
}
