<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Browser\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\EditLockBundle\Application\Broadcaster;
use Phil\WikiBundle\Integration\EditLock\WikiBlockStore;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A wiki whose pages are edited by several members at once, in the directory `PHIL_WIKI_BROWSER_DIR`.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public static function directory(): string
    {
        return (string) getenv('PHIL_WIKI_BROWSER_DIR');
    }

    /** Creates the database, once. */
    public function install(): void
    {
        if (is_file(self::directory().'/wiki.sqlite')) {
            return;
        }

        $this->boot();
        $manager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($manager instanceof EntityManagerInterface);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return self::directory().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return self::directory().'/log';
    }

    /**
     * Its bundles, read from the directory of the class rather than from the project directory.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/config/bundles.php';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => false], 'router' => ['utf8' => true]]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///'.self::directory().'/wiki.sqlite']]);
        $container->extension('phil_wiki', ['edit_lock' => ['enabled' => true]]);
        $container->extension('phil_edit_lock', ['seconds' => 30, 'holder_provider' => Writers::class, 'policy' => Writers::class, 'block_store' => WikiBlockStore::class]);

        $services = $container->services()->defaults()->autowire();
        $services->set('logger', NullLogger::class);
        $services->set(Writers::class);
        $services->set(Hub::class);
        $services->alias(Broadcaster::class, Hub::class);
        $services->set(Site::class)->public()->tag('controller.service_arguments');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 4).'/edit-lock-bundle/config/routes.php')->prefix('/_edit-lock');
        $routes->add('page', '/')->controller([Site::class, 'page']);
        $routes->add('new', '/new')->controller([Site::class, 'create']);
        $routes->add('draft', '/draft')->controller([Site::class, 'draft']);
        $routes->add('hub', '/hub')->controller([Site::class, 'hub']);
    }
}
