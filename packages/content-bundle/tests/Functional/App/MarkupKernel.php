<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App;

use Override;
use Phil\ContentBundle\Application\Publication\BodyConverter;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application without content, whose environment gives the bundles and their order: what publishes a body depends on
 * them.
 */
final class MarkupKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__.'/markup';
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-content-bundle-markup-test/'.hash('xxh128', __DIR__).'/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->getCacheDir().'/log';
    }

    private function getBundlesPath(): string
    {
        return __DIR__.'/markup/bundles_'.('markup_last' === $this->environment ? 'last' : 'first').'.php';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->services()->set('logger', NullLogger::class);
        $container->services()->alias('test.body_converter', BodyConverter::class)->public();

        if (str_starts_with($this->environment, 'markup_')) {
            $container->services()->set(PlainReaders::class);
            $container->extension('phil_markup', ['added_formats' => ['plain' => ['label' => 'Plain', 'reader' => PlainReaders::class]]]);
        }
    }
}
