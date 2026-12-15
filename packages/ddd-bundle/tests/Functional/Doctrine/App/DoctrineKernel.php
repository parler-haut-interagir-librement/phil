<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Doctrine\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with DoctrineBundle on SQLite (`config/bundles.php`) and a `Ticket` entity whose identifier columns name no type. Its
 * domain is scanned the way an application scans the identifiers of a domain it excludes from its services: only
 * the `*Id.php` files, autoconfigured.
 */
final class DoctrineKernel extends Kernel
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
        return sys_get_temp_dir().'/phil-ddd-bundle-test/'.hash('xxh128', __DIR__).'/doctrine/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-ddd-bundle-test/'.hash('xxh128', __DIR__).'/doctrine/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'mappings' => [
                    'App' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Domain/Model',
                        'prefix' => 'Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\Model',
                    ],
                ],
            ],
        ]);

        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load('Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\\', __DIR__.'/Domain/*Id.php');
    }
}
