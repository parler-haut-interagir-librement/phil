<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Functional\Sms;

use Override;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Directory;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Subjects;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Notifier\Event\SentMessageEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application that texts its members and reads their answers, with phil/sms-bundle: the texter's transport delivers
 * nothing, and what it is given is read from the events of Symfony Notifier. Its directory writes a Canadian number
 * without its country code.
 */
final class SmsKernel extends Kernel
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
        return sys_get_temp_dir().'/phil-notifications-bundle-test/'.hash('xxh128', __DIR__).'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-notifications-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    /**
     * Beside the kernel, out of a `config/` directory, where the kernel would write its configuration reference.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/bundles.php';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'notifier' => ['texter_transports' => ['provider' => 'null://null']],
        ]);
        $container->extension('phil_sms', ['default_region' => 'CA', 'replies' => ['stop' => 'You will receive no more texts.']]);
        $container->extension('phil_notifications', [
            'store' => 'memory',
            'message_bus' => null,
            'recipient_directory' => Directory::class,
            'types' => [
                'seat.freed' => ['channels' => ['site', 'sms'], 'title' => 'A seat is free', 'body' => 'Book it.'],
                'seat.lost' => ['channels' => ['site', 'sms'], 'title' => 'Your seat is lost', 'body' => 'Book again.', 'delivery' => 'first_success'],
            ],
        ]);

        $services = $container->services()->defaults()->autowire();
        $services->set('logger', NullLogger::class);
        // See ChatKernel: installed on its own, the bundle has the dispatcher in development only.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
        $services->set(Directory::class)->args([[], [], ['42' => '514 555-0142', '43' => '+15145550143']]);
        $services->set(Subjects::class)->autoconfigure();
        $services->set(SentTexts::class)->public()->tag('kernel.event_listener', ['event' => SentMessageEvent::class]);
    }
}
