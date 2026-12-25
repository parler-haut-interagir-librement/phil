<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application where every recipe is installed and the routes of the showcase are mounted under `/components`, on or
 * off as its configuration says; its cache is where the test says. With `$hasFilters`, two filters stand for those of
 * phil/markup-bundle and phil/highlight-bundle.
 */
final class ShowcaseKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $showcase the configuration `phil_ux_kit.showcase`
     */
    public function __construct(
        private readonly string $directory,
        private readonly array $showcase,
        private readonly string $subdirectory = '',
        private readonly bool $hasFilters = false,
    ) {
        parent::__construct('test', true);
    }

    private function getBundlesPath(): string
    {
        return __DIR__.'/showcase-bundles.php';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->directory.'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->directory.'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'web_link' => ['enabled' => true],
            'set_locale_from_accept_language' => true,
            'enabled_locales' => ['en', 'fr'],
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('phil_ux_kit', ['showcase' => $this->showcase, 'components' => ['subdirectory' => $this->subdirectory]]);
        $container->extension('twig', ['strict_variables' => true, 'paths' => array_fill_keys(TestKernel::recipeTemplates(), null)]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->services()->set('logger', RecordingLogger::class)->public();

        if ($this->hasFilters) {
            $container->services()->set(ShowcaseFilters::class)->tag('twig.attribute_extension')->tag('twig.runtime');
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilUxKitBundle/config/routes.php')->prefix('/components');
    }
}
