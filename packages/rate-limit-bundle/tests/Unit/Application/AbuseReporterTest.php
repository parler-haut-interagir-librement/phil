<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Application;

use Override;
use Phil\IpAnonymizer\Truncation;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Contract\AbuseMemory;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use Phil\RateLimitBundle\Infrastructure\Abuse\CacheAbuseMemory;
use Phil\RateLimitBundle\Infrastructure\IpAnonymizer\TruncatedClient;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingEvents;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\RateLimitBundle\Tests\Unit\Fixture\ThrowingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(AbuseReporter::class)]
#[CoversClass(AbuseDetected::class)]
final class AbuseReporterTest extends TestCase
{
    private MockClock $clock;

    private RecordingEvents $events;

    private RecordingLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09 10:00:00');
        $this->events = new RecordingEvents();
        $this->logger = new RecordingLogger();
    }

    public function testAReportIsDispatchedAndLoggedWithTheClientsNetwork(): void
    {
        $this->reporter()->report('rate_limit.refused', $this->request('203.0.113.7', 'search'), ['limiter' => 'search', 'form' => null]);

        self::assertEquals([new AbuseDetected('rate_limit.refused', '203.0.113.0', 'search', ['limiter' => 'search', 'form' => null])], $this->events->events);
        self::assertSame([[LogLevel::WARNING, 'Abuse detected: {kind}.', ['kind' => 'rate_limit.refused', 'client' => '203.0.113.0', 'route' => 'search', 'limiter' => 'search', 'form' => null]]], $this->logger->records);
    }

    public function testAnIpv6ClientIsLoggedAsItsNetwork(): void
    {
        $this->reporter()->report('spam_protection.honeypot', $this->request('2001:db8:1:2::7'));

        self::assertSame('2001:db8:1::', $this->logger->records[0][2]['client'] ?? null);
    }

    public function testTheDetailsNeverReplaceWhatTheReporterFound(): void
    {
        $this->reporter()->report('standard_webhooks.signature', $this->request('203.0.113.7', 'hook'), ['kind' => 'other', 'client' => '203.0.113.7', 'route' => 'elsewhere', 'id' => 'msg_1']);

        self::assertSame(['kind' => 'standard_webhooks.signature', 'client' => '203.0.113.0', 'route' => 'hook', 'id' => 'msg_1'], $this->logger->records[0][2]);
    }

    public function testOneClientRepeatingOneAbuseOnOneRouteIsLoggedOnceAWindow(): void
    {
        $reporter = $this->reporter();

        $reporter->report('rate_limit.refused', $this->request('203.0.113.7', 'search'));
        $reporter->report('rate_limit.refused', $this->request('203.0.113.8', 'search'));
        self::assertSame([['rate_limit.refused', '203.0.113.0', 'search']], $this->logged(), 'Two hosts of one network are one client.');

        $reporter->report('rate_limit.banned', $this->request('203.0.113.7', 'search'));
        $reporter->report('rate_limit.refused', $this->request('198.51.100.2', 'search'));
        $reporter->report('rate_limit.refused', $this->request('203.0.113.7', 'contact'));
        $reporter->report('rate_limit.refused', $this->request('203.0.113.7'));
        self::assertSame([
            ['rate_limit.refused', '203.0.113.0', 'search'],
            ['rate_limit.banned', '203.0.113.0', 'search'],
            ['rate_limit.refused', '198.51.100.0', 'search'],
            ['rate_limit.refused', '203.0.113.0', 'contact'],
            ['rate_limit.refused', '203.0.113.0', null],
        ], $this->logged(), 'Another kind, client or route is another line.');

        $this->clock->sleep(59);
        $reporter->report('rate_limit.refused', $this->request('203.0.113.7', 'search'));
        self::assertCount(5, $this->logged());

        $this->clock->sleep(1);
        $reporter->report('rate_limit.refused', $this->request('203.0.113.7', 'search'));
        self::assertCount(6, $this->logged(), 'The window over, the abuse is logged again.');

        self::assertCount(8, $this->events->events, 'Every report is dispatched.');
    }

    public function testTheFingerprintSeparatesTheKindTheClientAndTheRoute(): void
    {
        $memory = new class implements AbuseMemory {
            /** @var list<array{string, int}> */
            public array $calls = [];

            #[Override]
            public function isNew(string $fingerprint, int $seconds): bool
            {
                $this->calls[] = [$fingerprint, $seconds];

                return true;
            }
        };

        new AbuseReporter($this->logger, null, new TruncatedClient(new Truncation()), $memory, 30)->report('rate_limit.refused', $this->request('203.0.113.7', 'search'));

        self::assertSame([["rate_limit.refused\x00203.0.113.0\x00search", 30]], $memory->calls);
    }

    public function testTheWindowIsTheReportersOwn(): void
    {
        $reporter = new AbuseReporter($this->logger, null, null, new CacheAbuseMemory(new ArrayAdapter(), $this->clock), 600);

        $reporter->report('bot_detection.robot_verdict');

        $this->clock->sleep(599);
        $reporter->report('bot_detection.robot_verdict');
        $this->clock->sleep(1);
        $reporter->report('bot_detection.robot_verdict');

        self::assertCount(2, $this->logger->records);
    }

    public function testWithoutMemoryEveryReportIsLogged(): void
    {
        $reporter = new AbuseReporter($this->logger);

        $reporter->report('bot_detection.robot_verdict');
        $reporter->report('bot_detection.robot_verdict');

        self::assertCount(2, $this->logger->records);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testAMemoryThatFailsNeitherStopsNorHidesAReport(bool $reads): void
    {
        $reporter = new AbuseReporter($this->logger, $this->events, null, new CacheAbuseMemory(new ThrowingPool($reads), $this->clock));

        $reporter->report('bot_detection.robot_verdict');
        $reporter->report('bot_detection.robot_verdict');

        self::assertCount(2, $this->events->events);
        self::assertCount(2, $this->logger->records);
    }

    public function testWithoutAnonymizerOrRequestNoClientIsKept(): void
    {
        $reporter = new AbuseReporter($this->logger, $this->events);

        $reporter->report('rate_limit.refused', $this->request('203.0.113.7', 'search'));
        $this->reporter()->report('bot_detection.robot_verdict');

        self::assertEquals([new AbuseDetected('rate_limit.refused', null, 'search'), new AbuseDetected('bot_detection.robot_verdict')], $this->events->events);
    }

    public function testARequestWithoutAddressOrNamedRouteKeepsNeither(): void
    {
        $request = Request::create('/');
        $request->server->remove('REMOTE_ADDR');
        $request->attributes->set('_route', ['not', 'a', 'name']);

        $this->reporter()->report('rate_limit.refused', $request);

        self::assertEquals([new AbuseDetected('rate_limit.refused')], $this->events->events);
    }

    public function testWithoutLoggerTheMemoryIsLeftAlone(): void
    {
        $pool = new ArrayAdapter();
        $reporter = new AbuseReporter(null, $this->events, null, new CacheAbuseMemory($pool, $this->clock));

        $reporter->report('rate_limit.refused');

        self::assertCount(1, $this->events->events);
        self::assertSame([], $pool->getValues());
    }

    /**
     * @return list<array{mixed, mixed, mixed}> the kind, client and route of each line logged
     */
    private function logged(): array
    {
        return array_map(static fn (array $record): array => [$record[2]['kind'] ?? null, $record[2]['client'] ?? null, $record[2]['route'] ?? null], $this->logger->records);
    }

    private function reporter(): AbuseReporter
    {
        return new AbuseReporter($this->logger, $this->events, new TruncatedClient(new Truncation()), new CacheAbuseMemory(new ArrayAdapter(), $this->clock));
    }

    private function request(string $address, ?string $route = null): Request
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => $address]);

        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }

        return $request;
    }
}
