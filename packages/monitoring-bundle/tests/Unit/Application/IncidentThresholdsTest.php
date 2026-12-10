<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\MonitoringBundle\Application\HealthChecker;
use Phil\MonitoringBundle\Application\IncidentThresholds;
use Phil\MonitoringBundle\Domain\Contract\CheckStreakStore;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;
use Phil\MonitoringBundle\Domain\Status\HealthStatus;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\MonitoringBundle\Domain\ValueObject\CheckResult;
use Phil\MonitoringBundle\Domain\ValueObject\CheckStreak;
use Phil\MonitoringBundle\Infrastructure\Store\CacheCheckStreakStore;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingLogger;
use Phil\MonitoringBundle\Tests\Unit\Support\StubCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IncidentThresholds::class)]
#[CoversClass(CheckStreak::class)]
#[CoversClass(HealthChecker::class)]
final class IncidentThresholdsTest extends TestCase
{
    private MockClock $clock;

    private CacheCheckStreakStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-25 10:00:00 UTC');
        $this->store = new CacheCheckStreakStore(new ArrayAdapter());
    }

    /**
     * The sequence of the veille: degraded on the first two failures, an incident on the third, kept open by a failure
     * during its recovery, closed after two successes in a row.
     */
    public function testAnIncidentOpensAndClosesOnItsThresholds(): void
    {
        $thresholds = new IncidentThresholds($this->store, 3, 2);
        $rounds = [];

        foreach (['down', 'down', 'down', 'up', 'down', 'up', 'up', 'up'] as $round) {
            $this->clock->sleep(60);
            $result = $thresholds->confirm($this->databaseResult('down' === $round ? CheckOutcome::down('connection refused') : CheckOutcome::up('3 ms')), $this->clock->now());
            $rounds[] = [$result->status(), $result->outcome->summary, $result->incidentSince?->format('H:i')];
        }

        self::assertSame([
            [HealthStatus::Degraded, 'Failing, 1 of 3: connection refused', null],
            [HealthStatus::Degraded, 'Failing, 2 of 3: connection refused', null],
            [HealthStatus::Down, 'connection refused', '10:03'],
            [HealthStatus::Down, 'Recovering, 1 of 2: 3 ms', '10:03'],
            [HealthStatus::Down, 'connection refused', '10:03'],
            [HealthStatus::Down, 'Recovering, 1 of 2: 3 ms', '10:03'],
            [HealthStatus::Up, '3 ms', null],
            [HealthStatus::Up, '3 ms', null],
        ], $rounds);
    }

    public function testAnIncidentKeepsTheMomentItOpenedThroughFurtherFailures(): void
    {
        $thresholds = new IncidentThresholds($this->store, 2, 1);
        $since = [];

        for ($round = 0; $round < 4; ++$round) {
            $this->clock->sleep(60);
            $since[] = $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $this->clock->now())->incidentSince?->format('H:i');
        }

        self::assertSame([null, '10:02', '10:02', '10:02'], $since);
    }

    public function testASuccessBeforeTheThresholdStartsTheFailuresAgain(): void
    {
        $thresholds = new IncidentThresholds($this->store, 2, 1);
        $now = $this->clock->now();

        $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $now);
        $thresholds->confirm($this->databaseResult(CheckOutcome::up()), $now);

        self::assertSame('Failing, 1 of 2: x', $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $now)->outcome->summary);
        self::assertSame(HealthStatus::Down, $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $now)->status());
    }

    public function testADegradedRoundCountsAsASuccessAndKeepsItsStatus(): void
    {
        $thresholds = new IncidentThresholds($this->store, 1, 2);
        $now = $this->clock->now();

        $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $now);
        $recovering = $thresholds->confirm($this->databaseResult(CheckOutcome::degraded('slow')), $now);
        $closed = $thresholds->confirm($this->databaseResult(CheckOutcome::degraded('slow')), $now);

        self::assertSame([HealthStatus::Down, 'Recovering, 1 of 2: slow'], [$recovering->status(), $recovering->outcome->summary]);
        self::assertSame([HealthStatus::Degraded, 'slow', null], [$closed->status(), $closed->outcome->summary, $closed->incidentSince]);
        self::assertSame(HealthStatus::Degraded, $thresholds->confirm($this->databaseResult(CheckOutcome::degraded('slow')), $now)->status());
    }

    public function testASummaryLeftEmptyIsNotAnnounced(): void
    {
        $thresholds = new IncidentThresholds($this->store, 2, 2);
        $now = $this->clock->now();

        self::assertSame('Failing, 1 of 2', $thresholds->confirm($this->databaseResult(CheckOutcome::down('')), $now)->outcome->summary);
        $thresholds->confirm($this->databaseResult(CheckOutcome::down('')), $now);
        self::assertSame('Recovering, 1 of 2', $thresholds->confirm($this->databaseResult(CheckOutcome::up()), $now)->outcome->summary);
    }

    public function testOneRoundEachWayReportsEveryRoundAsItRan(): void
    {
        $thresholds = new IncidentThresholds($this->store);
        $now = $this->clock->now();
        $down = $thresholds->confirm($this->databaseResult(CheckOutcome::down('x')), $now);

        self::assertSame([HealthStatus::Down, 'x', $now], [$down->status(), $down->outcome->summary, $down->incidentSince]);
        self::assertNull($thresholds->confirm($this->databaseResult(CheckOutcome::up()), $now)->incidentSince);
    }

    public function testTheResultKeepsItsNameAndDuration(): void
    {
        $result = new IncidentThresholds($this->store, 2)->confirm(new CheckResult('cache.app', CheckOutcome::down('x'), 17), $this->clock->now());

        self::assertSame(['cache.app', 17], [$result->name, $result->durationMilliseconds]);
        self::assertSame(1, $this->store->streak('cache.app')->failures);
        self::assertSame(0, $this->store->streak('database')->failures);
    }

    public function testAStoreThatFailsIsLoggedAndTheRoundReportedAsItRan(): void
    {
        $exception = new RuntimeException('Redis is gone');
        $store = new readonly class($exception) implements CheckStreakStore {
            public function __construct(private RuntimeException $exception)
            {
            }

            #[Override]
            public function streak(string $check): CheckStreak
            {
                return new CheckStreak();
            }

            #[Override]
            public function save(string $check, CheckStreak $streak): void
            {
                throw $this->exception;
            }
        };
        $logger = new RecordingLogger();
        $result = $this->databaseResult(CheckOutcome::down('x'));

        self::assertSame($result, new IncidentThresholds($store, 3, 1, $logger)->confirm($result, $this->clock->now()));
        self::assertSame([['error', 'The streak of the health check {check} could not be kept.', ['check' => 'database', 'exception' => $exception]]], $logger->logs);
    }

    public function testAStoreThatFailsWithoutALoggerIsReportedAsItRan(): void
    {
        $store = new readonly class implements CheckStreakStore {
            #[Override]
            public function streak(string $check): CheckStreak
            {
                throw new RuntimeException('Redis is gone');
            }

            #[Override]
            public function save(string $check, CheckStreak $streak): void
            {
            }
        };
        $result = $this->databaseResult(CheckOutcome::down('x'));

        self::assertSame($result, new IncidentThresholds($store, 3)->confirm($result, $this->clock->now()));
    }

    #[TestWith([0, 1])]
    #[TestWith([1, 0])]
    public function testAThresholdIsOneRoundAtLeast(int $failures, int $successes): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('An incident opens and closes after one round at least.');

        new IncidentThresholds($this->store, $failures, $successes);
    }

    public function testTheCheckerConfirmsEachResultAtTheMomentOfItsRound(): void
    {
        $checker = new HealthChecker([StubCheck::answering('database', CheckOutcome::down('x')), StubCheck::answering('cache.app', CheckOutcome::up())], $this->clock, null, new IncidentThresholds($this->store, 1, 1));

        $report = $checker->report();

        self::assertEquals([new DateTimeImmutable('2026-11-25 10:00:00 UTC'), null], [$report->results[0]->incidentSince, $report->results[1]->incidentSince]);
        self::assertSame(HealthStatus::Down, $report->status());
    }

    #[TestWith([-1, 0])]
    #[TestWith([0, -1])]
    public function testAStreakCountsNoNegativeRound(int $failures, int $successes): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('A streak counts no less than 0 rounds.');

        new CheckStreak($failures, $successes);
    }

    public function testAStreakStartsEmpty(): void
    {
        $streak = new CheckStreak();

        self::assertSame([0, 0, null], [$streak->failures, $streak->successes, $streak->incidentSince]);
    }

    private function databaseResult(CheckOutcome $outcome): CheckResult
    {
        return new CheckResult('database', $outcome, 0);
    }
}
