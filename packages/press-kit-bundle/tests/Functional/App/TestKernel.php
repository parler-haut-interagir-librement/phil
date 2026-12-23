<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Functional\App;

use Override;
use Phil\PressKitBundle\Application\Contract\KitFiles;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as the press kits need: FrameworkBundle with its translator, TwigBundle, the kits in memory,
 * the files of their media from TestKitFiles, and the public pages under /press, and in French under /fr/presse.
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
        return sys_get_temp_dir().'/phil-press-kit-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-press-kit-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'en',
            'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_press_kit', ['store' => 'memory', 'archive' => ['max_bytes' => 64]]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(TestKitFiles::class);
        $services->alias(KitFiles::class, TestKitFiles::class);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilPressKitBundle/config/routes.php')->prefix('/press');
        $routes->import('@PhilPressKitBundle/config/routes.php')->prefix('/fr/presse')->namePrefix('fr_')->defaults(['_locale' => 'fr']);
    }
}
