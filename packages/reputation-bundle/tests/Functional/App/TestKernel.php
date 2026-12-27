<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Reputation;
use Phil\ReputationBundle\Tests\Unit\Fixture\Subjects;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use Phil\UxKitBundle\PhilUxKitBundle;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs. `memory` has FrameworkBundle alone, and `test` everything: the ledger on
 * a SQLite file, the pages, and the packages the bundle links. `browser` is `test` for the pages of the browser suite.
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
        return sys_get_temp_dir().'/phil-reputation-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * Creates the tables again from the schema the bundles give to the ORM.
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
     * The templates of the recipes, where the manifests of the kit copy them.
     */
    private function installRecipe(): string
    {
        $templates = self::root().'/templates';
        $kit = \dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2);

        foreach (['skip-link', 'table', 'timeline'] as $recipe) {
            new Filesystem()->mirror($kit.'/'.$recipe.'/templates/components', $templates.'/components/ui', options: ['override' => true]);
        }

        return $templates;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $full = 'memory' !== $this->environment;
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
            'lock' => $full ? 'flock' : false,
            'cache' => ['app' => 'cache.adapter.array'],
        ]);

        $services = $container->services();

        if ($full) {
            QueryCountingMiddleware::register($container);
            $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => self::root().'/reputation-'.$this->environment.'.sqlite'], 'orm' => []]);
            $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
            $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipe()]]);
            $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
            $user = static fn (string $role = 'ROLE_USER'): array => ['password' => 'unused', 'roles' => [$role]];
            $container->extension('security', [
                'password_hashers' => [InMemoryUser::class => 'plaintext'],
                'providers' => ['people' => ['memory' => ['users' => ['ada' => $user(), 'bob' => $user(), 'zoe@example.org' => $user(), 'mod' => $user('ROLE_MODERATOR'), 'max' => $user('ROLE_MODERATOR')]]]],
                'firewalls' => ['main' => ['provider' => 'people', 'http_basic' => null]],
            ]);
            $services->set(Members::class)->public()->autoconfigure();
            $services->set(Subjects::class)->args([['answer:1' => 'Where the <b> dice are', 'answer:2' => 'How to paint', '42' => 'A number']])->public();
            $container->extension('phil_qa', ['reputation' => ['service' => Reputation::class]]);
            $container->extension('phil_trust_levels', [
                'evaluation' => ['activity_source' => Members::class],
                'ladder' => ['levels' => [['name' => 'visitor'], ['name' => 'helper', 'requires' => ['at_least' => ['answers' => 1, 'reputation' => 21]]]], 'privileges' => ['tag' => 'helper']],
            ]);
        }

        $container->extension('phil_reputation', $full ? [
            'subjects' => Subjects::class,
            'pages' => ['enabled' => true, 'history' => 60],
            'moderation' => ['target_type' => 'member'],
        ] : ['store' => 'memory']);

        if ($full) {
            $services->set(Heard::class)->args([new Reference('doctrine.dbal.default_connection')])->public()
                ->tag('kernel.event_listener', ['event' => ReputationChanged::class])
                ->tag('kernel.event_listener', ['event' => SerialVotingDetected::class]);
        }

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
        if ('memory' !== $this->environment) {
            $routes->import('@PhilReputationBundle/config/routes.php')->prefix('/reputation');
        }
    }
}
