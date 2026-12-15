<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Tests\Functional\BackOffice;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An EasyAdmin back office as small as the site's settings need: FrameworkBundle with the forms and their stateless
 * CSRF protection, SecurityBundle with an open firewall, TwigBundle with the Twig components and the extras EasyAdmin's
 * layout uses, DoctrineBundle without a table, as EasyAdmin's services need it, EasyAdmin with the dashboard
 * `Dashboard` under `/admin`, and the bundle with two settings of the site, one for each role, kept in memory. Only the
 * preferences are imported from the bundle's routes, so that the site's settings are reached through the dashboard
 * alone. The roles come from `X-Roles`.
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

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-settings-bundle-back-office/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'csrf_protection' => true,
            'form' => ['csrf_protection' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('security', [
            'firewalls' => ['main' => ['security' => false]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->extension('phil_settings', [
            'store' => 'memory',
            'sections' => ['site' => []],
            'settings' => [
                'site.open' => ['type' => 'boolean', 'default' => true, 'scope' => 'site', 'section' => 'site'],
                'site.motto' => ['type' => 'text', 'default' => 'Hello', 'scope' => 'site', 'section' => 'site', 'role' => 'ROLE_EDITOR', 'max_length' => 40],
            ],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('security.authorization_checker', BackOfficeChecker::class)->args([service('request_stack')])->public();
        $services->set(Dashboard::class)->autowire()->autoconfigure();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'easyadmin.routes');
        $routes->import(__DIR__.'/../../../config/routes.php')->prefix('/preferences');
    }
}
