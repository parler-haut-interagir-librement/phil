<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Functional\App;

use Override;
use Phil\ExpensesBundle\Domain\Event\ExpenseApproved;
use Phil\ExpensesBundle\Domain\Event\ExpenseSubmitted;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle on an in-memory SQLite database, and a
 * policy in Canadian dollars with meals whose GST and QST are recovered.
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
        return sys_get_temp_dir().'/phil-expenses-bundle-test/'.hash('xxh128', __DIR__);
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
        $container->extension('phil_expenses', [
            'currency' => 'CAD',
            'policy' => 'Keep every receipt above 25 $.',
            'receipt_required_above' => '25.00',
            'second_approval_above' => '1000.00',
            'mileage' => ['rate' => '0.70'],
            'taxes' => ['GST' => '5', 'QST' => '9.975'],
            'categories' => [
                'meals' => ['label' => 'Meals', 'account' => '5100', 'taxes' => ['GST', 'QST']],
                'travel' => ['label' => 'Travel', 'account' => '5200'],
            ],
        ]);

        $container->services()->set(RecordingListener::class)
            ->public()
            ->tag('kernel.event_listener', ['event' => ExpenseSubmitted::class, 'method' => 'onSubmitted'])
            ->tag('kernel.event_listener', ['event' => ExpenseApproved::class, 'method' => 'onApproved']);

        // Nothing the tests do is meant to be logged; the default logger would print it.
        $container->services()->set('logger', NullLogger::class);

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $container->services()->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $container->services()->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $container->services()->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }
}
