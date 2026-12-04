<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Functional\App;

use Override;
use Phil\Milestones\MilestoneUnlocked;
use Phil\MilestonesBundle\Domain\Event\GoalClosed;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle with Messenger, DoctrineBundle on SQLite, TwigBundle,
 * two goals, two events of its own counted toward them, a clock the test moves, and a listener of the goals' events.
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
        return sys_get_temp_dir().'/phil-milestones-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-milestones-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'messenger' => ['default_bus' => 'messenger.bus.default', 'buses' => ['messenger.bus.default' => []]],
        ]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_milestones', ['goals' => [
            'members' => [
                'counter' => 'people',
                'milestones' => [
                    ['id' => 'two', 'threshold' => 2, 'label' => 'Two members'],
                    ['id' => 'ten', 'threshold' => 10, 'unlock' => 'by_administration'],
                ],
                'count' => [['event' => MemberJoined::class]],
            ],
            'pledges' => [
                'counter' => 'amount',
                'milestones' => [['id' => 'first-thousand', 'threshold' => 100_000]],
                'count' => [['event' => OrderPaid::class]],
            ],
        ]]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args(['2026-12-01 15:00:00 UTC'])->public();
        $listener = $services->set(RecordedEvents::class)->public();

        foreach ([MilestoneUnlocked::class, GoalClosed::class] as $event) {
            $listener->tag('kernel.event_listener', ['event' => $event]);
        }

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }
}
