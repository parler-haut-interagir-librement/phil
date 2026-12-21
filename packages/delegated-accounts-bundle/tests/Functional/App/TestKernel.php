<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Functional\App;

use Override;
use Phil\DelegatedAccountsBundle\Tests\Fixtures\AllMinors;
use Phil\DelegatedAccountsBundle\Tests\Fixtures\RecordingSwitchListener;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle with the ORM on SQLite, both stores in
 * the database, a clock the tests move, a source in which every account is a minor, and a switch listener found by
 * autoconfiguration.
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
        return sys_get_temp_dir().'/phil-delegated-accounts-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-delegated-accounts-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'test' => true, 'http_method_override' => false, 'handle_all_throwables' => true]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/delegations.sqlite'],
            'orm' => [],
        ]);
        $container->extension('phil_delegated_accounts', ['clock' => 'test.clock', 'minors' => AllMinors::class]);

        $services = $container->services()->defaults()->autoconfigure();
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
        $services->set('test.clock', MockClock::class)->args(['2026-12-22 09:00:00', 'UTC'])->public();
        $services->set(AllMinors::class);
        $services->set(RecordingSwitchListener::class)->public();
        // What phil/identity-provider-bundle injects, kept for the tests: nothing in this application uses it.
        $services->alias('test.delegations', Delegations::class)->public();
    }
}
