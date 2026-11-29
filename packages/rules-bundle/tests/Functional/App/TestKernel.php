<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Functional\App;

use Override;
use Phil\RulesBundle\Domain\Event\RuleDefined;
use Phil\RulesBundle\Domain\Event\RuleRemoved;
use Phil\RulesBundle\Tests\Fixtures\CartTotal;
use Phil\RulesBundle\Tests\Fixtures\LessonCompleted;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle on SQLite, SecurityBundle with people
 * in memory, two scopes, a condition type registered by its attribute and one by its tag, a fact provider
 * autoconfigured, a clock the tests move and a listener of the named rules.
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

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-rules-bundle-test/'.hash('xxh128', __DIR__);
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
        $container->extension('security', [
            'providers' => ['users' => ['memory' => ['users' => ['ada' => ['roles' => ['ROLE_USER']], 'bob' => ['roles' => ['ROLE_USER']]]]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('phil_rules', ['scopes' => ['course.access', 'commerce.price']]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args(['2026-11-28 10:00:00 UTC'])->public();
        $services->set(LessonCompleted::class);
        $services->set(CartTotal::class)->autoconfigure(false)->tag('phil_rules.condition_type', ['scope' => 'commerce.price']);
        $services->set(CourseFacts::class);
        $services->set(RecordedEvents::class)->public()
            ->tag('kernel.event_listener', ['event' => RuleDefined::class])
            ->tag('kernel.event_listener', ['event' => RuleRemoved::class]);

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->autowire(false)->autoconfigure(false)->public()
            ->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }
}
