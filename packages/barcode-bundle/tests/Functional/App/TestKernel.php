<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Functional\App;

use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle with the validator and the translator in French,
 * Twig, a scanner that types a prefix and `~` for the group separator, and a page that draws codes and the scanner
 * field.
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
        return sys_get_temp_dir().'/phil-barcode-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-barcode-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a secret of the test application',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr',
            'validation' => true,
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->extension('phil_barcode', [
            'render' => ['dark' => '#112233'],
            'scanner' => ['prefix' => '@', 'group_separator' => '~', 'camera' => false],
        ]);
        $container->services()->alias('test.phil_barcode.barcodes', 'phil_barcode.barcodes')->public();
        $container->services()->alias('test.validator', 'validator')->public();
        $container->services()->alias('test.twig', 'twig')->public();

        // Installed on its own, the bundle has symfony/event-dispatcher only for development, which Symfony takes as
        // no dispatcher for the kernel: the application gives it one, as any application does.
        $container->services()->set('event_dispatcher', EventDispatcher::class)->public();
    }
}
