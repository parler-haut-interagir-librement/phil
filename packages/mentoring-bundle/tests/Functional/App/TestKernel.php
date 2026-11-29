<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Functional\App;

use Override;
use Phil\MentoringBundle\Domain\Event\MentorshipCompleted;
use Phil\MentoringBundle\Domain\Event\MentorshipProposed;
use Phil\MentoringBundle\Domain\Event\MentorshipStarted;
use Phil\MentoringBundle\Domain\Event\SharedNoteAdded;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle on SQLite, and a listener of the
 * mentorships.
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
        return sys_get_temp_dir().'/phil-mentoring-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-mentoring-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);

        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->extension('phil_mentoring', ['max_mentees' => 2]);

        $services = $container->services();
        $listener = $services->set(RecordedEvents::class)->public();

        foreach ([MentorshipProposed::class, MentorshipStarted::class, SharedNoteAdded::class, MentorshipCompleted::class] as $event) {
            $listener->tag('kernel.event_listener', ['event' => $event]);
        }

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }
}
