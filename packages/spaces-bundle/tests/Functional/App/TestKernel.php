<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\Spaces\ModuleDefinition;
use Phil\SpacesBundle\Tests\Unit\Fixture\Modules;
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

/**
 * An application as small as the bundle needs. `memory` has FrameworkBundle alone, `bare` adds Doctrine on a SQLite
 * file, and `test` everything: the pages, and the groups of phil/groups-bundle described by the class of the
 * documentation. `browser` is `test` for the pages of the browser suite. `without_csrf` and `without_pages` are `test` without the CSRF protection, the second without the
 * pages either.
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

    #[Override]
    public function boot(): void
    {
        if ($this->hasEverything()) {
            DocumentedCode::load();
        }

        parent::boot();
    }

    public static function root(): string
    {
        return sys_get_temp_dir().'/phil-spaces-bundle-test/'.hash('xxh128', __DIR__);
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

    private function hasEverything(): bool
    {
        return !\in_array($this->environment, ['memory', 'bare'], true);
    }

    private function hasPages(): bool
    {
        return \in_array($this->environment, ['test', 'browser'], true);
    }

    /**
     * The template of the recipe, where the kit's manifest copies it.
     */
    private function installRecipe(): string
    {
        $templates = self::root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);
        new Filesystem()->mirror($kit.'/skip-link/templates/components', $templates.'/components/ui', options: ['override' => true]);
        new Filesystem()->dumpFile($templates.'/plain.html.twig', "{{ is_granted('ROLE_USER') ? 'signed in' : 'visitor' }}");
        new Filesystem()->dumpFile($templates.'/space.html.twig', "{% set space = space_ref('group', app.request.query.get('id')) %}{{ is_granted('meetings.manage', space) ? 'manages' : 'reads' }} {{ is_granted('forum.post', space) ? 'posts' : 'listens' }} {{ space_view('group', app.request.query.get('id')).activeModules|keys|join(',') }}");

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
            'csrf_protection' => $this->hasPages(),
            'assets' => $full,
        ]);

        if ('memory' !== $this->environment) {
            QueryCountingMiddleware::register($container);
            $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/spaces-'.$this->environment.'.sqlite'], 'orm' => []]);
        }

        $services = $container->services();

        if ($full) {
            $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
            $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipe()]]);
            $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
            $user = static fn (string $role = 'ROLE_USER'): array => ['password' => 'unused', 'roles' => [$role]];
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers' => ['people' => ['memory' => ['users' => ['ada' => $user(), 'bob' => $user(), 'cleo' => $user(), 'zoe' => $user(), 'root' => $user('ROLE_STAFF')]]]],
                'firewalls' => ['main' => ['provider' => 'people', 'http_basic' => null]],
            ]);
            $container->extension('phil_groups', ['creation' => ['privilege' => null], 'default_modules' => ['meetings'], 'pages' => false]);
            $services->set(DocumentedCode::GROUP_SPACES)->autowire()->autoconfigure();
            $services->set('app.module.meetings', ModuleDefinition::class)->factory(GroupModules::meetings(...))->tag('phil_spaces.module');
            $services->set(StaffVoter::class)->tag('security.voter');
        }

        $container->extension('phil_spaces', ['store' => 'memory' === $this->environment ? 'memory' : 'doctrine', 'modules' => Modules::all(), 'pages' => 'without_pages' !== $this->environment]);
        $services->set('logger', NullLogger::class);

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->hasPages()) {
            $routes->import('@PhilSpacesBundle/config/routes.php')->prefix('/spaces');
        }

        $routes->add('app_group', '/groups/{slug}')->template('plain.html.twig');
        $routes->add('app_space', '/space')->template('space.html.twig');
    }
}
