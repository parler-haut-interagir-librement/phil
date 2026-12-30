<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Mapping\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with DoctrineBundle on SQLite, whose contexts `Billing` and `Ordering` each hold an entity in their
 * domain, and which keeps an entity of its own out of any domain, in `Legacy`. The domains are not scanned as services.
 */
final class MappingKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $orm     the `doctrine.orm` configuration
     * @param array<string, mixed> $options the `phil_ddd` configuration, over the namespace of `src/`
     */
    public function __construct(private readonly array $orm = [], private readonly array $options = [], private readonly string $directory = __DIR__)
    {
        parent::__construct('test', true);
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

        return sys_get_temp_dir().'/phil-ddd-bundle-test/'.hash('xxh128', __DIR__.json_encode([$this->orm, $this->options], \JSON_THROW_ON_ERROR)).'/mapping';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'messenger' => ['default_bus' => 'command.bus', 'buses' => ['command.bus' => null]],
        ]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => $this->orm]);
        $container->extension('phil_ddd', $this->options + ['context_mappings' => ['namespace' => __NAMESPACE__.'\src']]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->defaults()->autowire()->autoconfigure()
            ->load(__NAMESPACE__.'\src\\', __DIR__.'/src/')->exclude(__DIR__.'/src/*/Domain/');
    }

    private function configureRoutes(): void
    {
    }
}
