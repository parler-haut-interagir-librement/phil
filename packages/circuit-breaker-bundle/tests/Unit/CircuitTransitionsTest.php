<?php

declare(strict_types=1);

namespace Phil\CircuitBreakerBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\CircuitBreaker\CircuitBreaker;
use Phil\CircuitBreaker\CircuitBreakers;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitPolicy;
use Phil\CircuitBreaker\CircuitState;
use Phil\CircuitBreaker\Event\CircuitClosed;
use Phil\CircuitBreaker\Event\CircuitHalfOpened;
use Phil\CircuitBreaker\Event\CircuitOpened;
use Phil\CircuitBreakerBundle\Infrastructure\Log\CircuitTransitionLogger;
use Phil\CircuitBreakerBundle\Infrastructure\Monitoring\CircuitsHealthCheck;
use Phil\CircuitBreakerBundle\PhilCircuitBreakerBundle;
use Phil\CircuitBreakerBundle\Tests\Unit\Fixture\InMemoryCircuitStore;
use Phil\CircuitBreakerBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\CircuitBreakerBundle\Tests\Unit\Fixture\SwitchableOverride;
use Phil\MonitoringBundle\Domain\Status\HealthStatus;
use Phil\MonitoringBundle\PhilMonitoringBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The changes of the circuits seen from outside: dispatched, logged, and read by the health check of
 * phil/monitoring-bundle.
 */
#[CoversClass(PhilCircuitBreakerBundle::class)]
#[CoversClass(CircuitTransitionLogger::class)]
#[CoversClass(CircuitsHealthCheck::class)]
final class CircuitTransitionsTest extends TestCase
{
    private const array POLICY = ['failure_rate_percent' => 50, 'minimum_calls' => 2, 'window_seconds' => 60, 'open_seconds' => 30];

    public function testTheBreakersDispatchThroughTheEventDispatcherAndTheLoggerListens(): void
    {
        $container = $this->load(['circuits' => ['http.payments' => self::POLICY]]);

        self::assertEquals(new Reference('event_dispatcher', ContainerBuilder::NULL_ON_INVALID_REFERENCE), $container->getDefinition(CircuitBreakers::class)->getArgument(4));
        $logger = $container->getDefinition(CircuitTransitionLogger::class);
        self::assertEquals([new Reference('logger', ContainerBuilder::IGNORE_ON_INVALID_REFERENCE)], $logger->getArguments());
        self::assertSame([['channel' => 'circuit_breaker']], $logger->getTag('monolog.logger'));
        self::assertSame([['event' => CircuitOpened::class], ['event' => CircuitHalfOpened::class], ['event' => CircuitClosed::class]], $logger->getTag('kernel.event_listener'));
    }

    public function testAChangeOfACircuitIsLoggedInTheCompiledContainer(): void
    {
        $container = $this->load(['state_store' => 'app.circuits', 'clock' => 'app.clock', 'circuits' => ['http.payments' => self::POLICY]]);
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->register('logger', RecordingLogger::class)->setPublic(true);
        $container->register('app.circuits')->setSynthetic(true);
        $container->register('app.clock')->setSynthetic(true);
        $container->setAlias('test.breakers', CircuitBreakers::class)->setPublic(true);
        $container->addCompilerPass(new RegisterListenersPass());
        $container->compile(true);
        $container->set('app.circuits', new InMemoryCircuitStore());
        $container->set('app.clock', $clock = new MockClock('2026-01-01T00:00:00+00:00'));

        $breakers = $container->get('test.breakers');
        self::assertInstanceOf(CircuitBreakers::class, $breakers);
        $breaker = $breakers->get(CircuitKey::of('http.payments'));
        $breaker->recordFailure();
        $breaker->recordFailure();

        $clock->sleep(30);
        $breaker->recordSuccess();

        $logger = $container->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);
        self::assertSame([LogLevel::WARNING, LogLevel::NOTICE, LogLevel::NOTICE], array_column($logger->logs, 0));
    }

    public function testTheLoggerWritesALinePerChange(): void
    {
        $logger = new RecordingLogger();
        $listener = new CircuitTransitionLogger($logger);
        $key = CircuitKey::of('http.payments');
        $at = new DateTimeImmutable('2026-01-01T00:00:00+00:00');

        $listener(new CircuitOpened($key, CircuitState::Closed, $at));
        $listener(new CircuitHalfOpened($key, CircuitState::Open, $at));
        $listener(new CircuitClosed($key, CircuitState::HalfOpen, $at));

        self::assertSame([
            [LogLevel::WARNING, 'The circuit "{circuit}" opened: its calls go to their fallback.', ['circuit' => 'http.payments', 'state' => 'open', 'previous' => 'closed']],
            [LogLevel::NOTICE, 'The circuit "{circuit}" is half-open: trial calls pass.', ['circuit' => 'http.payments', 'state' => 'half_open', 'previous' => 'open']],
            [LogLevel::NOTICE, 'The circuit "{circuit}" closed: its calls pass again.', ['circuit' => 'http.payments', 'state' => 'closed', 'previous' => 'half_open']],
        ], $logger->logs);
    }

    public function testTheLoggerNeedsNoLogger(): void
    {
        new CircuitTransitionLogger()(new CircuitOpened(CircuitKey::of('http.payments'), CircuitState::Closed, new DateTimeImmutable('2026-01-01T00:00:00+00:00')));

        $this->expectNotToPerformAssertions();
    }

    public function testTheHealthCheckJoinsMonitoringWhenItsBundleIsRegistered(): void
    {
        $container = $this->load(['circuits' => ['http.payments' => self::POLICY]], monitoring: true);
        $check = $container->getDefinition(CircuitsHealthCheck::class);

        self::assertEquals([new Reference(CircuitBreakers::class)], $check->getArguments());
        self::assertTrue($check->hasTag(PhilMonitoringBundle::HEALTH_CHECK_TAG));
        self::assertFalse($this->load(['circuits' => ['http.payments' => self::POLICY]])->hasDefinition(CircuitsHealthCheck::class), 'auto, without the bundle');
        self::assertFalse($this->load(['circuits' => ['http.payments' => self::POLICY], 'integrations' => ['monitoring' => 'off']], monitoring: true)->hasDefinition(CircuitsHealthCheck::class));
        self::assertTrue($this->load(['circuits' => ['http.payments' => self::POLICY], 'integrations' => ['monitoring' => 'on']], monitoring: true)->hasDefinition(CircuitsHealthCheck::class));
        self::assertTrue($this->load(['circuits' => ['http.payments' => self::POLICY], 'integrations' => ['monitoring' => 'auto']], monitoring: true)->hasDefinition(CircuitsHealthCheck::class));
    }

    public function testMonitoringOnWithoutItsBundleFailsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_circuit_breaker.integrations.monitoring is on, but the bundle of phil_monitoring is not registered.');

        $this->load(['circuits' => ['http.payments' => self::POLICY], 'integrations' => ['monitoring' => 'on']]);
    }

    public function testTheHealthCheckIsDegradedWhileACircuitIsNotClosed(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00+00:00');
        $store = new InMemoryCircuitStore();
        $override = new SwitchableOverride();
        $policy = CircuitPolicy::of(50, 2, 60, 30);
        $payments = new CircuitBreaker(CircuitKey::of('http.payments'), $policy, $store, $override, $clock);
        $search = new CircuitBreaker(CircuitKey::of('http.search'), $policy, $store, $override, $clock);
        $mail = new CircuitBreaker(CircuitKey::of('smtp'), $policy, $store, $override, $clock);
        $check = new CircuitsHealthCheck(new CircuitBreakers([$payments, $search, $mail]));

        self::assertSame('circuits', $check->name());
        self::assertSame('third_parties', new CircuitsHealthCheck(new CircuitBreakers([]), 'third_parties')->name());
        self::assertSame([HealthStatus::Up, '3 closed.'], [$check->check()->status, $check->check()->summary]);

        $payments->recordFailure();
        $payments->recordFailure();

        $mail->recordFailure();
        $mail->recordFailure();
        self::assertSame([HealthStatus::Degraded, 'Open: http.payments, smtp.'], [$check->check()->status, $check->check()->summary]);

        $clock->sleep(30);
        $search->recordFailure();
        $search->recordFailure();
        self::assertSame([HealthStatus::Degraded, 'Open: http.search. Half-open: http.payments, smtp.'], [$check->check()->status, $check->check()->summary]);

        $search->recordSuccess();
        $clock->sleep(30);
        $payments->recordSuccess();
        $search->recordSuccess();
        self::assertSame([HealthStatus::Degraded, 'Half-open: smtp.'], [$check->check()->status, $check->check()->summary]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config, bool $monitoring = false): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if ($monitoring) {
            $monitoringExtension = new PhilMonitoringBundle()->getContainerExtension();
            self::assertNotNull($monitoringExtension);
            $container->registerExtension($monitoringExtension);
        }

        $extension = new PhilCircuitBreakerBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
