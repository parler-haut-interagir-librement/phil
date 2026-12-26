<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Override;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBundle\Application\Menus;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * An application that imports the package as doc/installation.md says, with the menus of doc/menus.md.
 *
 * The environment `voter` asks a voter for each menu and has its own template of the list; `browser` lets anyone in, has
 * its own layout and keeps its database in a file.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private const string PACKAGE = __DIR__.'/../../..';

    public static function directory(): string
    {
        return sys_get_temp_dir().'/phil-menu-builder-ui-test/'.hash('xxh128', __DIR__);
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return self::directory().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return self::directory().'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->import(self::PACKAGE.'/config/services.php');
        $container->import(__DIR__.'/config/menus.yaml');
        $container->parameters()->set('phil_menu_builder_ui.locales', ['en', 'fr']);

        $services = $container->services();
        $services->set(SiteController::class)->autowire()->tag('controller.service_arguments');
        $services->set('logger', NullLogger::class);
        $services->alias('test.'.Menus::class, Menus::class)->public();
        $services->alias('test.'.Destinations::class, Destinations::class)->public();

        $container->extension('framework', [
            'secret' => 'test',
            'test' => 'browser' !== $this->environment,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'csrf_protection' => true,
            'session' => 'browser' === $this->environment ? ['save_path' => self::directory().'/sessions'] : ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['default_path' => __DIR__.'/translations', 'paths' => [self::PACKAGE.'/translations']],
        ]);

        $templates = [self::PACKAGE.'/templates' => 'PhilMenuBuilderUi'];
        $container->extension('twig', [
            'strict_variables' => true,
            'default_path' => __DIR__.'/templates',
            'paths' => 'voter' === $this->environment ? [__DIR__.'/templates/menu-builder' => 'PhilMenuBuilderUi', ...$templates] : $templates,
        ]);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', ...('browser' === $this->environment ? ['path' => self::directory().'/browser.sqlite'] : ['memory' => true])],
            'orm' => ['mappings' => ['PhilMenuBuilderUi' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => self::PACKAGE.'/src/Domain/Model',
                'prefix' => 'Phil\MenuBuilderUi\Domain\Model',
            ]]],
        ]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => [
                'admin' => ['password' => 'x', 'roles' => ['ROLE_ADMIN']],
                'editor' => ['password' => 'x', 'roles' => ['ROLE_EDITOR']],
                'member' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['lazy' => true, 'http_basic' => null]],
        ]);

        if ('voter' === $this->environment) {
            $services->set(FooterVoter::class)->autoconfigure();
            $container->parameters()->set('phil_menu_builder_ui.attribute', 'MENU_EDIT');
        }

        if ('browser' === $this->environment) {
            $services->set(OpenMenuAccess::class);
            $services->alias(MenuAccess::class, OpenMenuAccess::class);
            $container->parameters()->set('phil_menu_builder_ui.layout', 'browser.html.twig');
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(self::PACKAGE.'/config/routes.php')->prefix('/admin/menus');
        $routes->add('app_home', '/')->controller(SiteController::class);
        $routes->add('app_page', '/pages/{slug}')->controller(SiteController::class);
    }
}
