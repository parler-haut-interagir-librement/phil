<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Report;

use Phil\Bench\Exception\InvalidBaseline;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Measurement;
use Phil\Bench\Report\BaselineStore;
use Phil\Bench\Report\Environment;
use Phil\Bench\Result;
use Phil\Bench\Series;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(BaselineStore::class)]
#[CoversClass(Environment::class)]
#[CoversClass(InvalidBaseline::class)]
final class BaselineStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-bench-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        putenv(Environment::MACHINE_VARIABLE);
        new Filesystem()->remove($this->directory);
    }

    public function testABaselineComesBackAsItWas(): void
    {
        $series = new Series([new Measurement(10, 2, 30, 4, -5), new Measurement(11, 2, 31)]);

        $this->store()->save([$this->measured('benchA', $series)]);

        self::assertEquals(['C::benchA' => $series], $this->store()->load());
        self::assertSame([$this->directory.'/deep/baseline-mac.json'], glob($this->directory.'/deep/*'));
    }

    public function testARunReplacesItsSubjectsOnly(): void
    {
        $this->store()->save([$this->measured('benchB', $this->series(1)), $this->measured('benchC', $this->series(2))]);
        $this->store()->save([$this->measured('benchC', $this->series(3)), $this->measured('benchA', $this->series(4))]);

        self::assertEquals(['C::benchA' => $this->series(4), 'C::benchB' => $this->series(1), 'C::benchC' => $this->series(3)], $this->store()->load());
        self::assertSame(['C::benchA', 'C::benchB', 'C::benchC'], array_keys($this->store()->load()));
    }

    public function testABaselineOfAnotherPhpVersionIsRefusedThenReplaced(): void
    {
        $this->store('PHP 8.5.1')->save([$this->measured('benchA', $this->series(1))]);

        try {
            $this->store('PHP 8.6.0')->load();
            self::fail('The baseline was accepted.');
        } catch (InvalidBaseline $invalidBaseline) {
            self::assertSame('The baseline was measured on PHP 8.5.1, and this run is on PHP 8.6.0: measure it again with --baseline.', $invalidBaseline->getMessage());
        }

        $this->store('PHP 8.6.0')->save([$this->measured('benchB', $this->series(2))]);

        self::assertSame(['C::benchB'], array_keys($this->store('PHP 8.6.0')->load()));
    }

    public function testOtherIniSettingsHaveABaselineOfTheirOwn(): void
    {
        $directory = $this->directory.'/deep';
        $default = new BaselineStore(Environment::current(), $directory);
        $opcache = new BaselineStore(Environment::current(['opcache.enable_cli' => '1', 'precision' => '12']), $directory);
        $sameSettings = new BaselineStore(Environment::current(['precision' => '12', 'opcache.enable_cli' => '1']), $directory);
        $otherValue = new BaselineStore(Environment::current(['opcache.enable_cli' => '1', 'precision' => '14']), $directory);

        $default->save([$this->measured('benchA', $this->series(1))]);
        $opcache->save([$this->measured('benchB', $this->series(2))]);
        $otherValue->save([$this->measured('benchC', $this->series(3))]);

        self::assertSame(['C::benchA'], array_keys($default->load()));
        self::assertSame(['C::benchB'], array_keys($sameSettings->load()));
        self::assertSame(['C::benchC'], array_keys($otherValue->load()));
    }

    public function testAMachineNameNeverLeadsToTheBaselineOfOtherSettings(): void
    {
        $settings = Environment::current(['precision' => '12'])->settings;

        self::assertSame(substr(hash('sha256', 'precision=12'), 0, 12), $settings);
        self::assertSame('var/bench/baseline-mac+'.$settings.'.json', new BaselineStore(new Environment('mac', 'PHP', $settings))->file);
    }

    public function testAMissingBaselineSaysHowToMakeIt(): void
    {
        $this->expectExceptionObject(new InvalidBaseline(\sprintf('No baseline of this machine with these settings at "%s/deep/baseline-mac.json": measure it with --baseline.', $this->directory)));

        $this->store()->load();
    }

    public function testADamagedBaselineIsRefused(): void
    {
        foreach (['{', '{"environment":"PHP","subjects":[{"name":"a","measurements":[]}]}'] as $content) {
            new Filesystem()->dumpFile($this->store()->file, $content);

            try {
                $this->store()->load();
                self::fail('The baseline was accepted.');
            } catch (InvalidBaseline $invalidBaseline) {
                self::assertStringStartsWith('The baseline "'.$this->store()->file.'" cannot be read, measure it again with --baseline: ', $invalidBaseline->getMessage());
                self::assertStringEndsWith(': '.$invalidBaseline->getPrevious()?->getMessage(), $invalidBaseline->getMessage());
                self::assertNotNull($invalidBaseline->getPrevious());
            }
        }
    }

    public function testADirectoryThatCannotBeCreatedIsSaid(): void
    {
        new Filesystem()->dumpFile($this->directory, '');

        $this->expectExceptionObject(new InvalidBaseline('The directory "'.$this->directory.'/deep" cannot be created.'));

        $this->store()->save([]);
    }

    public function testAFileThatCannotBeReplacedIsSaid(): void
    {
        new Filesystem()->mkdir($this->store()->file);

        $this->expectExceptionObject(new InvalidBaseline('The baseline "'.$this->store()->file.'" cannot be written.'));

        $this->store()->save([]);
    }

    public function testTheEnvironmentDescribesTheRun(): void
    {
        $environment = Environment::current(['b' => '2', 'a' => '1']);

        self::assertSame(php_uname('s').' '.php_uname('m').', PHP '.\PHP_VERSION.', a=1, b=2', $environment->description);
        self::assertSame(substr(hash('sha256', php_uname('n')), 0, 12), $environment->machine);
    }

    public function testTheMachineMayBeNamed(): void
    {
        putenv(Environment::MACHINE_VARIABLE.'=ci-runner_1.a');

        self::assertSame('var/bench/baseline-ci-runner_1.a.json', new BaselineStore(Environment::current())->file);
    }

    #[TestWith(['/runner'])]
    #[TestWith(['runner/'])]
    #[TestWith(["runner\n"])]
    public function testANameThatIsNotOneOfAFileIsRefused(string $name): void
    {
        putenv(Environment::MACHINE_VARIABLE.'='.$name);

        $this->expectExceptionObject(new InvalidSetting('PHIL_BENCH_MACHINE holds letters, digits, dots, dashes and underscores, "'.$name.'" given.'));

        Environment::current();
    }

    private function store(string $environment = 'PHP'): BaselineStore
    {
        return new BaselineStore(new Environment('mac', $environment), $this->directory.'/deep');
    }

    private function series(int $nanoseconds): Series
    {
        return new Series([new Measurement($nanoseconds, 1, 0)]);
    }

    private function measured(string $method, Series $series): Result
    {
        return new Result(new Variant('f', 'C', $method), $series, 1, true);
    }
}
