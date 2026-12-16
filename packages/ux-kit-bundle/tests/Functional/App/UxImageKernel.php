<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The application of the image recipes with Symfony UX Image: the `query://local` provider of the tests, a quality of
 * 70 and the preset `banner`, which ux_image_props() reads.
 */
final class UxImageKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * The bundles the kernel registers, listed in `ux-image-bundles.php` as an application lists them.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/ux-image-bundles.php';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-ux-kit-test/'.hash('xxh128', __DIR__).'/ux-image/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-ux-kit-test/'.hash('xxh128', __DIR__).'/ux-image/log';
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
            'router' => ['default_uri' => 'https://www.example.org'],
        ]);
        $container->extension('ux_image', [
            'provider' => 'query://local',
            'quality' => 70,
            'resolutions' => [1280, 640],
            'presets' => ['banner' => ['width' => 1280, 'height' => 400]],
        ]);
        $container->extension('twig', ['strict_variables' => true, 'paths' => array_fill_keys(TestKernel::recipeTemplates(), null)]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->services()->set(QueryImageProvider::class)->tag('ux_image.provider_factory', ['provider' => 'query']);
    }
}
