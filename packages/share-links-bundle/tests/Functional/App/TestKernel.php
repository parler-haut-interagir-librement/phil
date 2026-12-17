<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as the bundle needs: FrameworkBundle with its lock factory and a cache on disk, TwigBundle, the stores in
 * memory, the page of a handbook, and the routes of the links under `/s`.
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

    public function root(): string
    {
        return sys_get_temp_dir().'/phil-share-links-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'lock' => 'flock',
            // The limiter counts across requests, between which the kernel resets an array cache.
            'cache' => ['app' => 'cache.adapter.filesystem'],
            'router' => ['utf8' => true],
            // The password form keeps its CSRF token in the session.
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'mailer' => ['dsn' => 'null://null'],
            'default_locale' => 'en',
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_share_links', [
            'store' => 'memory',
            'pages' => ['renderer' => HandbookPages::class],
            'subscriptions' => ['sender' => 'pages@docs.example'],
        ]);

        $container->services()->set(HandbookPages::class);
        $container->services()->set(SentEmails::class)->public()->tag('kernel.event_listener', ['event' => MessageEvent::class]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilShareLinksBundle/config/routes/subscriptions.php')->prefix('/s');
        $routes->import('@PhilShareLinksBundle/config/routes.php')->prefix('/s');
    }
}
