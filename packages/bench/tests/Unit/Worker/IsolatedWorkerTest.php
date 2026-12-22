<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Worker;

use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Exception\WorkerFailed;
use Phil\Bench\Tests\Unit\Fixture\ProcessSubject;
use Phil\Bench\Variant;
use Phil\Bench\Worker\IsolatedWorker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(IsolatedWorker::class)]
final class IsolatedWorkerTest extends TestCase
{
    private const string FILE = __DIR__.'/../Fixture/ProcessSubject.php';

    /** This package alone, without any dependency: what a project that installs it in vendor-bin gives the process. */
    private const string BOOTSTRAP = __DIR__.'/../Fixture/bootstrap.php';

    public function testTheFileIsDescribedByAnotherProcess(): void
    {
        $variants = new IsolatedWorker(self::BOOTSTRAP)->describe(self::FILE);

        self::assertSame('benchPrint', $variants[0]->method);
        self::assertSame(ProcessSubject::class, $variants[0]->class);
        self::assertSame(1, $variants[0]->revolutions);
    }

    public function testEachMeasurementHasItsOwnProcess(): void
    {
        $worker = new IsolatedWorker(self::BOOTSTRAP);

        self::assertSame(1, $worker->measure($this->variant('benchOnlyOnce'))->revolutions);
        self::assertSame(1, $worker->measure($this->variant('benchOnlyOnce'))->revolutions);
    }

    public function testWhatABenchmarkPrintsIsNotItsAnswer(): void
    {
        self::assertGreaterThan(0, new IsolatedWorker(self::BOOTSTRAP)->measure($this->variant('benchPrint'))->nanoseconds);
    }

    public function testTheProcessTakesThePhpSettingsAndRunsWithoutXdebug(): void
    {
        $worker = new IsolatedWorker(self::BOOTSTRAP, ['precision' => '12', 'user_agent' => 'a=b"\\c;']);

        self::assertSame(1, $worker->measure($this->variant('benchEnvironment'))->revolutions);
    }

    #[DataProvider('failures')]
    public function testAFailureOfTheProcessIsReported(string $method, string $message): void
    {
        $this->expectException(WorkerFailed::class);
        $this->expectExceptionMessageMatches($message);

        new IsolatedWorker(self::BOOTSTRAP)->measure($this->variant($method));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function failures(): iterable
    {
        yield 'exception' => ['benchThrow', '/^RuntimeException: Broken \x{FFFD} subject \(.+ProcessSubject\.php:\d+\)$/u'];
        yield 'exit' => ['benchExit', '/^The process ended before its answer, with the exit code 3\.$/'];
        yield 'fatal error' => ['benchFatal', '/^The process ended before its answer, with the exit code 255: \S.*Allowed memory size .* on line \d+.*\S\z/s'];
    }

    public function testAProcessThatHangsIsStopped(): void
    {
        $this->expectExceptionObject(new WorkerFailed('The process took more than 0.5 seconds.'));

        new IsolatedWorker(self::BOOTSTRAP, timeout: 0.5)->measure($this->variant('benchHang'));
    }

    #[TestWith(['benchOnlyOnce', 60.0])]
    #[TestWith(['benchHang', 0.2])]
    public function testTheAnswerFileIsRemoved(string $method, float $timeout): void
    {
        $directory = sys_get_temp_dir().'/phil-bench-answers-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $worker = new IsolatedWorker(self::BOOTSTRAP, timeout: $timeout, temporaryDirectory: $directory);

        try {
            $worker->measure($this->variant($method));
        } catch (WorkerFailed) {
            // Only the file matters here.
        }

        self::assertTrue(rmdir($directory), 'The directory is empty.');
    }

    public function testAMissingBootstrapIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('No bootstrap file at "/nowhere.php".'));

        new IsolatedWorker('/nowhere.php');
    }

    public function testNoTimeAtAllIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('The timeout is 0.001 or more, 0 given.'));

        new IsolatedWorker(self::BOOTSTRAP, timeout: 0.0);
    }

    private function variant(string $method): Variant
    {
        return new Variant(self::FILE, ProcessSubject::class, $method, revolutions: 1, iterations: 1, warmup: 0);
    }
}
