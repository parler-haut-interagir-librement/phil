<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Worker;

use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Exception\InvalidBenchmark;
use Phil\Bench\Measurement;
use Phil\Bench\Tests\Unit\Fixture\MissingResetSubject;
use Phil\Bench\Tests\Unit\Fixture\WorkerModeSubject;
use Phil\Bench\Variant;
use Phil\Bench\Worker\BenchmarkReader;
use Phil\Bench\Worker\InProcessWorker;
use Phil\Bench\Worker\IsolatedWorker;
use Phil\Bench\Worker\Message;
use Phil\Bench\Worker\WorkerRequests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchmarkReader::class)]
#[CoversClass(InProcessWorker::class)]
#[CoversClass(Message::class)]
#[CoversClass(WorkerMode::class)]
#[CoversClass(WorkerRequests::class)]
final class WorkerModeTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../Fixture/';

    protected function setUp(): void
    {
        WorkerModeSubject::$calls = [];
        WorkerModeSubject::$kept = [];
    }

    public function testTheServicesAreResetAfterEachRequestOutOfItsTime(): void
    {
        $measurement = $this->measure('benchOneSite', 2);

        self::assertSame(['prepare', '[[]]', 'reset', '[[]]', 'reset', '[[]]', 'reset'], WorkerModeSubject::$calls);
        self::assertSame(2, $measurement->revolutions);
        self::assertGreaterThan(0, $measurement->nanoseconds);
        self::assertLessThan(20_000_000, $measurement->nanoseconds);
    }

    public function testTheRequestsGoToEachTenantInTurnAfterEachIsWarm(): void
    {
        $this->measure('benchTwoTenants', 3);

        self::assertSame(['north', 'south', 'north', 'south', 'north'], WorkerModeSubject::$calls);
    }

    public function testTheTimeAddsUpTheRequests(): void
    {
        $subject = static function (): void {
            usleep(2_000);
        };

        self::assertGreaterThanOrEqual(6_000_000, new WorkerRequests($subject, [], new WorkerMode(), new WorkerModeSubject())->serve(3));
    }

    public function testARequestIsForOneTenant(): void
    {
        $received = [];
        $subject = static function (mixed ...$arguments) use (&$received): void {
            $received[] = $arguments;
        };
        $requests = new WorkerRequests($subject, ['size' => 1], new WorkerMode(tenants: ['a', 'b', 'c']), new WorkerModeSubject());

        self::assertSame(0, $requests->serve(0));

        $requests->serve(3);

        self::assertSame([[['size' => 1], 'a'], [['size' => 1], 'b'], [['size' => 1], 'c']], $received);
    }

    public function testATenantWithoutARequestIsRefused(): void
    {
        self::assertSame(2, $this->measure('benchTwoTenants', 2)->revolutions);

        $this->expectExceptionObject(new InvalidBenchmark(WorkerModeSubject::class.'::benchTwoTenants measures 1 requests for 2 tenants: each needs one.'));

        $this->measure('benchTwoTenants', 1);
    }

    public function testWhatTheRequestsLeaveInTheProcessIsMeasured(): void
    {
        $leak = $this->measure('benchLeak', 10)->retainedMemory;

        self::assertGreaterThan(1_000_000, $leak);
        self::assertLessThan(2_000_000, $leak);
    }

    public function testTheCyclesOfTheRequestsAndOfThePreparationAreCollected(): void
    {
        self::assertEqualsWithDelta(0, $this->measure('benchCycles', 10)->retainedMemory, 50_000);
    }

    public function testThePeakIsTheOneOfTheRequests(): void
    {
        $held = memory_get_usage();
        self::assertSame(60_000_000, \strlen(str_repeat('x', 60_000_000)));

        self::assertEqualsWithDelta($held + 30_000_000, $this->measure('benchPeak', 1)->peakMemory, 10_000_000);
    }

    public function testAnotherSubjectRetainsNothingKnown(): void
    {
        self::assertNull(new InProcessWorker()->measure(new InProcessWorker()->describe(self::FIXTURES.'PlainSubject.php')[0])->retainedMemory);
    }

    public function testTheQueriesOfTheMeasuredCallsAreCounted(): void
    {
        foreach (new InProcessWorker()->describe(self::FIXTURES.'QueriesSubject.php') as $variant) {
            self::assertSame(12, new InProcessWorker()->measure($variant)->queries);
        }

        self::assertNull($this->measure('benchLeak', 1)->queries);
    }

    public function testTheModeAndTheCountsCrossTheProcesses(): void
    {
        $worker = new IsolatedWorker(self::FIXTURES.'bootstrap.php');
        $variants = $worker->describe(self::FIXTURES.'WorkerModeSubject.php');

        self::assertEquals(new InProcessWorker()->describe(self::FIXTURES.'WorkerModeSubject.php'), $variants);
        self::assertEquals([new WorkerMode('reset'), new WorkerMode(tenants: ['north', 'south'])], \array_slice(array_column($variants, 'workerMode'), 0, 2));

        $measurement = $worker->measure($worker->describe(self::FIXTURES.'QueriesSubject.php')[1]);

        self::assertSame(12, $measurement->queries);
        self::assertIsInt($measurement->retainedMemory);
    }

    public function testAResetThatDoesNotExistIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidBenchmark(MissingResetSubject::class.' has no public method absent(), which benchNothing() names.'));

        new InProcessWorker()->describe(self::FIXTURES.'MissingResetSubject.php');
    }

    private function measure(string $method, int $requests): Measurement
    {
        $variant = array_find(new InProcessWorker()->describe(self::FIXTURES.'WorkerModeSubject.php'), static fn (Variant $variant): bool => $method === $variant->method);
        self::assertInstanceOf(Variant::class, $variant);

        return new InProcessWorker()->measure($variant->with(revolutions: $requests));
    }
}
