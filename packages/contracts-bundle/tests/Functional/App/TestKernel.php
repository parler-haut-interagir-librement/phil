<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Functional\App;

use Override;
use Phil\ContractsBundle\Domain\Event\ContractCompleted;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle on an in-memory SQLite database, and an
 * HTML template signed by a client then a provider.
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
        return $this->root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function root(): string
    {
        return sys_get_temp_dir().'/phil-contracts-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->extension('phil_contracts', [
            'templates' => ['service' => [
                'version' => 2,
                'title' => 'Service agreement',
                'format' => 'html',
                'body' => '<p>{{ client }} hires {{ provider }}.</p>',
                'signers' => ['client', 'provider'],
                'term_months' => 12,
            ]],
        ]);

        $container->services()->set(RecordingListener::class)
            ->public()
            ->tag('kernel.event_listener', ['event' => SignatureRequested::class, 'method' => 'onRequested'])
            ->tag('kernel.event_listener', ['event' => ContractCompleted::class, 'method' => 'onCompleted']);

        // Nothing the tests do is meant to be logged; the default logger would print it.
        $container->services()->set('logger', NullLogger::class);
    }
}
