<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Functional\App;

use Override;
use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\ThemeBuilder\ThemeBuilder;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * An application that imports the services, the routes, the templates and the texts of the package, as doc/page.md says.
 *
 * The environment `open` has no security and no attribute; `unguarded`, no security and the default attribute; `browser`
 * is `open` with a layout of the application's own, which loads phil-ux and the scripts.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private const string PACKAGE = __DIR__.'/../../..';

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-theme-builder-test/'.hash('xxh128', __DIR__).'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-theme-builder-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->import(self::PACKAGE.'/config/services.php');
        // Composer installed phil/ux-css elsewhere than under this application.
        $container->parameters()->set('phil_theme_builder.sheets', PhilUx::paths());

        // Symfony leaves out the dispatcher of a project that requires it for development only, as this package alone does.
        $container->services()->set('event_dispatcher', EventDispatcher::class)->public()->tag('container.hot_path')->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);

        foreach ([ThemeBuilder::class, DtcgFormat::class, ShadcnFormat::class] as $service) {
            $container->services()->alias('test.'.$service, $service)->public();
        }

        $container->extension('framework', [
            'secret' => 'test',
            'test' => 'browser' !== $this->environment,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['paths' => [self::PACKAGE.'/translations']],
        ]);

        $templates = [self::PACKAGE.'/templates' => 'PhilThemeBuilder'];
        $container->extension('twig', [
            'strict_variables' => true,
            // The preview of the application comes first in the environment `open`.
            'paths' => 'open' === $this->environment ? [__DIR__.'/templates/theme' => 'PhilThemeBuilder', ...$templates] : [__DIR__.'/templates' => null, ...$templates],
        ]);

        if ('test' !== $this->environment) {
            if ('unguarded' !== $this->environment) {
                $container->parameters()->set('phil_theme_builder.attribute', null);
            }

            if ('browser' === $this->environment) {
                $container->parameters()->set('phil_theme_builder.layout', 'browser.html.twig');
            }

            return;
        }

        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => [
                'admin' => ['password' => 'x', 'roles' => ['ROLE_ADMIN']],
                'member' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['http_basic' => null]],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(self::PACKAGE.'/config/routes.php')->prefix('/admin/theme');
    }
}
