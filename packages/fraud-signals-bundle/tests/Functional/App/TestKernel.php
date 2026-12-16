<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Functional\App;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle with its cache and its lock factory, the configuration
 * of the recipe with a list of Tor exit nodes, and an HTTP client that answers the list.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string TOR = 'https://lists.example/tor.txt';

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
        return sys_get_temp_dir().'/phil-fraud-signals-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'lock' => 'flock',
            'cache' => ['app' => 'cache.adapter.array'],
            'http_client' => ['mock_response_factory' => ListServer::class],
        ]);
        $container->extension('phil_fraud_signals', [
            'lists_directory' => $this->root().'/lists',
            'policy' => ['observe' => true],
            'signals' => [
                'country_mismatches' => [['first' => 'billing', 'second' => 'shipping', 'weight' => 25]],
                'card_attempts' => ['enabled' => true],
                'velocity' => ['shipping-address' => ['limit' => 1, 'window' => 86_400, 'weight' => 30]],
                'ip_lists' => ['tor' => ['url' => self::TOR, 'weight' => 10]],
            ],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(ListServer::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }
}
