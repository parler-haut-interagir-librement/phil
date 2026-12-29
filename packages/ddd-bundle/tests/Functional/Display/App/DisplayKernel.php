<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Display\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with Twig, AssetMapper and StimulusBundle (`config/bundles.php`), whose contexts `Billing`, `Ordering`
 * and `Shared` each hold what they display. `Billing` and `Ordering` use the same file names on purpose.
 *
 * It configures only its own `assets/`, as the AssetMapper recipe does: the folders of the contexts come from the
 * bundle. The project directory is an argument, so that a test can add a context to a copy.
 */
final class DisplayKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $configuration the `phil_ddd` configuration
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly string $directory = __DIR__, private readonly array $configuration = [])
    {
        parent::__construct($environment, $debug);
    }

    #[Override]
    public function getProjectDir(): string
    {
        return $this->directory;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->temporaryDirectory().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->temporaryDirectory().'/log';
    }

    private function temporaryDirectory(): string
    {
        // A copy keeps its cache, and leaves with it.
        if (__DIR__ !== $this->directory) {
            return $this->directory.'/var';
        }

        return sys_get_temp_dir().'/phil-ddd-bundle-test/'.hash('xxh128', __DIR__.json_encode($this->configuration, \JSON_THROW_ON_ERROR)).'/display';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'asset_mapper' => ['paths' => ['assets/']],
            'messenger' => ['default_bus' => 'command.bus', 'buses' => ['command.bus' => null]],
        ]);
        $container->extension('phil_ddd', $this->configuration);

        $container->services()->set('logger', NullLogger::class);
    }

    private function configureRoutes(): void
    {
    }
}
