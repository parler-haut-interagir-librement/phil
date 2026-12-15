<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Functional\BackOffice;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An EasyAdmin back office as small as the explorer needs: FrameworkBundle, SecurityBundle with an open firewall,
 * TwigBundle with the Twig components and extras EasyAdmin's layout uses, DoctrineBundle on an SQLite file, EasyAdmin
 * with the dashboard `Dashboard` under `/admin` and its page `CoverPage`, and the bundle. The media routes are imported,
 * the explorer's are not: it answers only on the dashboard. The roles come from `X-Roles`.
 */
final class BackOfficeKernel extends Kernel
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
        return $this->root().'/cache';
    }

    #[Override]
    public function getShareDir(): string
    {
        return $this->root().'/share';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function root(): string
    {
        return sys_get_temp_dir().'/phil-media-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('security', [
            'firewalls' => ['main' => ['security' => false]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components']);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/media.sqlite'], 'orm' => []]);
        $container->extension('phil_media', ['storage_dir' => $this->root().'/files']);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('security.authorization_checker', BackOfficeChecker::class)->args([service('request_stack')])->public();
        $services->set(Dashboard::class)->autowire()->autoconfigure();
        $services->set(CoverPage::class)->autowire()->tag('ea.admin_route_controller')->tag('controller.service_arguments')->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/../../../config/routes.php')->prefix('/media');
        $routes->import('.', 'easyadmin.routes');
    }
}
