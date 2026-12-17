<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Functional\App;

use Override;
use Phil\SecretsRotationBundle\Tests\Fixtures\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * FrameworkBundle and the bundle (`config/bundles.php`), the rings kept in a directory of the test's own, two secrets, a fixed clock and a
 * logger that keeps what it is told.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(
        private readonly string $directory,
    ) {
        parent::__construct('test', true);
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
        $container->extension('framework', ['secret' => 'test', 'test' => true, 'http_method_override' => false, 'php_errors' => ['log' => true]]);
        $container->extension('phil_secrets_rotation', [
            'directory' => $this->directory.'/rings',
            'secrets' => [
                'webhooks' => ['retirement' => 'after', 'retirement_window' => 'P1D', 'max_age' => 'P90D'],
                'remember-me' => ['retirement' => 'immediately', 'generator' => 'text'],
            ],
        ]);

        $services = $container->services();
        $services->set('logger', RecordingLogger::class)->public();
        $services->set('clock', MockClock::class)->args(['2026-12-01 00:00:00'])->public();
    }
}
