<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Command;

use Phil\Bench\Command\RunCommand;
use Phil\Bench\Measurement;
use Phil\Bench\Report\BaselineStore;
use Phil\Bench\Report\Environment;
use Phil\Bench\Result;
use Phil\Bench\Series;
use Phil\Bench\Tests\Unit\Fixture\ProcessSubject;
use Phil\Bench\Tests\Unit\Fixture\QueriesSubject;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(RunCommand::class)]
final class RunCommandTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../Fixture/';

    private string $storage;

    protected function setUp(): void
    {
        $this->storage = sys_get_temp_dir().'/phil-bench-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->storage);
    }

    public function testTheResultsAreATable(): void
    {
        [$status, $display] = $this->execute(['--filter' => 'benchOnlyOnce', '--iterations' => 1]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertMatchesRegularExpression('/\| benchOnlyOnce \| 1    \| 1   \| [\d.]+ [KM]iB +\| [\d.]+ (?:ns|µs) +\| ±0\.0 %    \|\n/', $display);
        self::assertDirectoryDoesNotExist($this->storage);
    }

    public function testARunIsComparedWithTheBaselineOfTheMachine(): void
    {
        $queries = ['paths' => [self::FIXTURES.'QueriesSubject.php'], '--filter' => 'benchThreeQueriesPerRequest', '--retries' => 0];

        [$status, $display] = $this->execute(['--baseline' => true, ...$queries]);
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringNotContainsString('Verdict', $display);

        $store = new BaselineStore(Environment::current(), $this->storage);
        $name = QueriesSubject::class.'::benchThreeQueriesPerRequest';
        self::assertCount(5, $store->load()[$name]->measurements);

        [$status, $display] = $this->execute(['--compare' => true, '--tolerance' => 100_000, ...$queries]);
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('| same ', $display);

        $store->save([$this->measured($name, 12, 2)]);
        [$status, $display] = $this->execute(['--compare' => true, '--tolerance' => 100_000, ...$queries]);
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString(', more queries than 2', $display);
    }

    public function testASlowerSubjectFailsTheComparisonUnlessTolerated(): void
    {
        $store = new BaselineStore(Environment::current(), $this->storage);
        $store->save([$this->measured(ProcessSubject::class.'::benchIrregular', 1_000_000, 0)]);

        $input = ['--compare' => true, '--filter' => 'benchIrregular', '--retries' => 0];

        self::assertSame(Command::FAILURE, $this->execute($input)[0]);
        self::assertSame(Command::SUCCESS, $this->execute(['--tolerance' => 100_000, ...$input])[0]);
    }

    public function testASubjectWithoutABaselineIsNotARegression(): void
    {
        new BaselineStore(Environment::current(), $this->storage)->save([]);

        self::assertSame(Command::SUCCESS, $this->execute(['--compare' => true, '--filter' => 'benchPrint', '--retries' => 0])[0]);
    }

    public function testAComparisonNeedsABaselineAndValidOptions(): void
    {
        foreach ([
            'No baseline of this machine with these settings at' => ['--compare' => true],
            '--baseline and --compare exclude each other.' => ['--compare' => true, '--baseline' => true],
            'The tolerance is 0 or more, -1 given.' => ['--tolerance' => -1],
        ] as $message => $input) {
            [$status, $display] = $this->execute(['--filter' => 'absent', ...$input]);

            self::assertSame(Command::INVALID, $status);
            self::assertStringContainsString($message, (string) preg_replace('/\s+/', ' ', $display));
        }
    }

    public function testABaselineOfNothingIsNotWritten(): void
    {
        self::assertSame(Command::SUCCESS, $this->execute(['--baseline' => true, '--filter' => 'absent'])[0]);
        self::assertDirectoryDoesNotExist($this->storage);
    }

    public function testTheJsonIsTheWholeOutput(): void
    {
        [$status, $display] = $this->execute(['--format' => 'json', '--filter' => 'benchPrint', '--ini' => ['precision=12']]);
        $read = json_decode($display, true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(Command::SUCCESS, $status);
        self::assertIsArray($read);
        self::assertIsArray($read['results']);
        self::assertCount(1, $read['results']);
        self::assertIsString($read['environment']);
        self::assertStringEndsWith(', precision=12', $read['environment']);
        self::assertIsArray($read['results'][0]);
        self::assertIsArray($read['results'][0]['times']);
        self::assertCount(1, $read['results'][0]['times']);

        self::assertJson($this->execute(['--format' => 'json', '--filter' => 'absent'])[1]);
    }

    public function testTheOptionsReplaceTheSettings(): void
    {
        [$status, $display] = $this->execute(['--filter' => 'benchOnlyOnce', '--revs' => 2, '--warmup' => 0]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('ProcessSubject::benchOnlyOnce  RuntimeException: The process already measured a benchmark.', $display);
    }

    public function testAnUnstableSubjectSaysSo(): void
    {
        [$status, $display] = $this->execute(['--filter' => 'benchIrregular', '--iterations' => 2, '--threshold' => 0, '--retries' => 1]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('unstable after 2 series', $display);
    }

    public function testAFailureDoesNotHideTheOtherResults(): void
    {
        [$status, $display] = $this->execute(['--filter' => 'benchPrint', 'paths' => [self::FIXTURES.'AnnotatedClassSubject.php', self::FIXTURES.'ProcessSubject.php']]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('AnnotatedClassSubject.php  Phil\Bench\Exception\InvalidBenchmark:', $display);
        self::assertStringContainsString('| benchPrint ', $display);
    }

    public function testThePhpSettingsAndTheTimeoutReachTheProcess(): void
    {
        self::assertSame(Command::SUCCESS, $this->execute(['--filter' => 'benchEnvironment', '--ini' => ['precision=12', 'user_agent=a=b"\\c;']])[0]);

        [$status, $display] = $this->execute(['--filter' => 'benchHang', '--timeout' => '0.5']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('The process took more than 0.5 seconds.', $display);
    }

    public function testNothingToMeasureIsSaid(): void
    {
        self::assertSame([Command::SUCCESS, "No benchmark to measure.\n"], $this->execute(['--group' => ['absent']]));
    }

    public function testTheTestsAreSearchedByDefault(): void
    {
        self::assertSame(['tests'], new Application()->addCommand(new RunCommand())?->getDefinition()->getArgument('paths')->getDefault());
    }

    public function testAnInvalidOptionIsRefused(): void
    {
        foreach (['=1', 'precision'] as $setting) {
            [$status, $display] = $this->execute(['--ini' => [$setting], '--filter' => 'absent']);

            self::assertSame(Command::INVALID, $status);
            self::assertStringContainsString('A php.ini setting is written name=value, "'.$setting.'" given.', $display);
        }

        [$status, $display] = $this->execute(['--revs' => 0]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('A number of revolutions is 1 or more, 0 given.', $display);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{int, string}
     */
    private function execute(array $input): array
    {
        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommand(new RunCommand());

        $tester = new ApplicationTester($application);
        $status = $tester->run(['command' => 'run', 'paths' => [self::FIXTURES.'ProcessSubject.php'], '--bootstrap' => self::FIXTURES.'bootstrap.php', '--storage' => $this->storage, ...$input]);

        return [$status, $tester->getDisplay(true)];
    }

    /**
     * Five identical iterations of a variant of that name.
     */
    private function measured(string $name, int $nanoseconds, int $queries): Result
    {
        [$class, $method] = explode('::', $name) + ['', ''];

        return new Result(new Variant('f', $class, $method), new Series(array_fill(0, 5, new Measurement($nanoseconds, 1, 0, $queries))), 1, true);
    }
}
