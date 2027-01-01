<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Functional\App;

use Override;
use Phil\FieldLayoutBundle\Tests\Fixtures\LearnerLayout;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle with forms, validation and the translator in `fr`,
 * TwigBundle, the layout `course` in a YAML file, `session` in a JSON file and `learner` declared by attributes. Without
 * Security, nobody holds the permission of `is_staff`.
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
        return sys_get_temp_dir().'/phil-field-layout-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-field-layout-bundle-test/'.hash('xxh128', __DIR__).'/log';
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
            'validation' => ['enabled' => true],
            'translator' => ['fallbacks' => ['fr'], 'default_path' => __DIR__.'/translations'],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_field_layout', [
            'layouts' => [
                'course' => __DIR__.'/layouts/course.yaml',
                'ids' => __DIR__.'/layouts/ids.yaml',
                'session' => ['file' => __DIR__.'/layouts/session.json'],
                'learner' => ['class' => LearnerLayout::class, 'context' => ['is_staff']],
            ],
            'permissions' => ['is_staff' => 'ROLE_ADMIN'],
        ]);

        // The services the tests use, which no service of the application asks for.
        $container->services()->alias('test.form.factory', 'form.factory')->public();
    }
}
