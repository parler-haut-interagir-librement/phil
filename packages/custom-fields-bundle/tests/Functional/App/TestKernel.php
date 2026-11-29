<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle with forms and the translator in `fr`, TwigBundle, and
 * the schema `course` kept in JSON files. Without Security, nobody holds the staff permission: the staff audience is
 * granted to every page.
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
        return sys_get_temp_dir().'/phil-custom-fields-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-custom-fields-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr',
            'form' => ['csrf_protection' => false],
            'translator' => ['fallbacks' => ['fr']],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_custom_fields', [
            'schemas' => ['course' => ['fields' => __DIR__.'/schemas/course.json', 'kits' => __DIR__.'/schemas/course.kits.json']],
            'staff_permission' => null,
        ]);

        // The services the tests use, which no service of the application asks for.
        $container->services()->alias('test.form.factory', 'form.factory')->public();
    }
}
