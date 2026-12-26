<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Override;
use Phil\ActivitypubBundle\Application\Event\ReplyReceived;
use Phil\ActivitypubBundle\Tests\Fixtures\Stores;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A site on a port of localhost, named by its environment, with everything the bundle offers and its data in SQLite.
 */
final class SiteKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    private const array RECIPES = ['alert', 'button', 'field', 'input', 'skip-link'];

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
    public function getShareDir(): string
    {
        return $this->root().'/share/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function port(): int
    {
        return (int) str_replace('site', '', $this->environment);
    }

    public function origin(): string
    {
        return 'http://localhost:'.$this->port();
    }

    /**
     * Makes the tables from the schema the ORM generates, which the listener of the bundle completes.
     */
    public function start(): void
    {
        $this->boot();
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $connection = $entityManager->getConnection();

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata([])->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function service(string $class): object
    {
        $service = $this->getContainer()->get($class);
        \assert($service instanceof $class);

        return $service;
    }

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $container->register('phil_activitypub.localhost_client', HttpClientInterface::class)->setFactory([Network::class, 'client']);
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-activitypub-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * The templates of the recipes, where the kit's manifests copy them.
     */
    private function installRecipes(): string
    {
        $templates = $this->root().'/templates';
        $kit = array_find([__DIR__.'/../../../../ux-kit-bundle', __DIR__.'/../../../vendor/phil/ux-kit-bundle'], static fn (string $directory): bool => is_file($directory.'/manifest.json')) ?? throw new LogicException('phil/ux-kit-bundle is not installed.');

        foreach (self::RECIPES as $recipe) {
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
            'cache' => ['app' => 'cache.adapter.array'],
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
        ]);
        $container->parameters()->set('.ux_toolkit.components.subdirectory', 'ui');
        $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'memory' => true], 'orm' => []]);
        $container->extension('phil_activitypub', [
            'hosts' => ['localhost:'.$this->port()],
            'local_actors' => SiteActors::class,
            'store' => 'doctrine',
            'key_secret' => Stores::SECRET,
            'fetch_actor' => 'alice',
            'federate_votes' => true,
            'pages' => ['actor' => 'alice'],
            'share' => ['enabled' => true],
        ]);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $container->services()
            ->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher'])
            ->alias(EventDispatcherInterface::class, 'event_dispatcher')
            ->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
        $container->services()->defaults()->autowire()
            ->set(SiteActors::class)->arg('$origin', $this->origin())->public()
            ->set(ReceivedReplies::class)->tag('kernel.event_listener', ['event' => ReplyReceived::class])->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $config = \dirname(__DIR__, 3).'/config';
        $routes->import($config.'/routes.php');
        $routes->import($config.'/share_routes.php')->prefix('/{_locale}');
    }
}
