<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Report;

use Phil\Bench\Comparison;
use Phil\Bench\Failure;
use Phil\Bench\Measurement;
use Phil\Bench\Report\Environment;
use Phil\Bench\Report\JsonReport;
use Phil\Bench\Report\Quantity;
use Phil\Bench\Report\TableReport;
use Phil\Bench\Result;
use Phil\Bench\Series;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(JsonReport::class)]
#[CoversClass(Quantity::class)]
#[CoversClass(TableReport::class)]
final class ReportsTest extends TestCase
{
    #[TestWith([999, '999.0 ns'])]
    #[TestWith([1_000, '1.000 µs'])]
    #[TestWith([999_999, '999.999 µs'])]
    #[TestWith([1_000_000, '1.000 ms'])]
    #[TestWith([1_000_000_000, '1.000 s'])]
    #[TestWith([2_500_000_000, '2.500 s'])]
    public function testATimeHasAReadableUnit(float $nanoseconds, string $expected): void
    {
        self::assertSame($expected, Quantity::duration($nanoseconds));
    }

    #[TestWith([0, '0 B'])]
    #[TestWith([1023, '1023 B'])]
    #[TestWith([1024, '1.0 KiB'])]
    #[TestWith([-2048, '-2.0 KiB'])]
    #[TestWith([1048575, '1024.0 KiB'])]
    #[TestWith([1048576, '1.00 MiB'])]
    #[TestWith([104857600, '100.00 MiB'])]
    #[TestWith([-1572864, '-1.50 MiB'])]
    public function testASizeHasAReadableUnit(float $bytes, string $expected): void
    {
        self::assertSame($expected, Quantity::bytes($bytes));
    }

    public function testATablePerClassWithoutTheColumnsNothingFills(): void
    {
        $output = new BufferedOutput();
        $report = new TableReport($output);
        $report->add($this->measured('App\\A', 'benchOne', [100, 100]));
        $report->add($this->measured('App\\A', 'benchTwo', [90, 110], '<b>', stable: false));

        self::assertSame('', $output->fetch());

        $report->add($this->measured('App\\B', 'benchThree', [100], measurement: new Measurement(400, 4, 1024, 5, 8192)));

        self::assertSame(<<<'TXT'
            +----------+-----+------+-----+--------- App\A ----+----------------------------------+
            | Subject  | Set | Revs | Its | Memory  | Mode     | Deviation                        |
            +----------+-----+------+-----+---------+----------+----------------------------------+
            | benchOne |     | 10   | 2   | 1.0 KiB | 100.0 ns | ±0.0 %                           |
            | benchTwo | <b> | 10   | 2   | 1.0 KiB | 100.0 ns | ±10.0 %, unstable after 3 series |
            +----------+-----+------+-----+---------+----------+----------------------------------+

            TXT, $output->fetch());

        $report->finish();

        self::assertSame(<<<'TXT'
            +------------+------+-----+---------+ App\B ---+-----------+---------+----------+
            | Subject    | Revs | Its | Memory  | Mode     | Deviation | Queries | Retained |
            +------------+------+-----+---------+----------+-----------+---------+----------+
            | benchThree | 10   | 1   | 1.0 KiB | 100.0 ns | ±0.0 %    | 1.25    | 2.0 KiB  |
            +------------+------+-----+---------+----------+-----------+---------+----------+

            TXT, $output->fetch());

        $report->finish();

        self::assertSame('', $output->fetch());
    }

    public function testAFailureFollowsTheResultsBeforeIt(): void
    {
        $output = new BufferedOutput(decorated: true);
        $report = new TableReport($output);
        $report->add($this->measured('A', 'benchOne', [100]));
        $report->add(new Failure('<f>', '<b>'));

        $display = $output->fetch();

        self::assertStringContainsString('benchOne', $display);
        self::assertStringEndsWith("\e[37;41m<f>\e[39;49m  <b>\n", $display);

        $report->finish();
        self::assertSame('', $output->fetch());
    }

    public function testTheVerdictsStandOut(): void
    {
        $output = new BufferedOutput(decorated: true);
        $report = new TableReport($output);
        $fast = $this->series([100, 100, 100, 100]);
        $slow = $this->series([200, 200, 200, 200]);

        foreach (['benchSlower' => [$fast, $slow], 'benchFaster' => [$slow, $fast], 'benchSame' => [$fast, $fast]] as $method => [$before, $after]) {
            $report->add(new Result(new Variant('f', 'C', $method), $after, 1, true), new Comparison($before, $after));
        }

        $before = new Series([new Measurement(100, 3, 0, 4)]);
        $after = new Series([new Measurement(100, 3, 0, 6)]);
        $report->add(new Result(new Variant('f', 'C', 'benchQueries'), $after, 1, true), new Comparison($before, $after));
        $report->add($this->measured('C', 'benchNew', [100]));
        $report->finish();

        $display = $output->fetch();

        self::assertMatchesRegularExpression('/benchSlower .*\| 100\.0 ns \| \+100\.0 % \| 0\.029 \| \e\[37;41mslower\e/', $display);
        self::assertMatchesRegularExpression('/benchFaster .*\| 200\.0 ns \| -50\.0 %  \| 0\.029 \| \e\[32mfaster\e/', $display);
        self::assertMatchesRegularExpression('/benchSame .*\| \+0\.0 %   \| 1\.000 \| same  /', $display);
        self::assertStringContainsString("\e[37;41mtoo few iterations, more queries than 1.33\e", $display);
        self::assertMatchesRegularExpression('/benchNew .*\|          \|          \|       \|  +\|\n/', $display);
    }

    public function testTheJsonHoldsTheWholeRun(): void
    {
        $output = new BufferedOutput();
        $report = new JsonReport($output, new Environment('mac', 'PHP 8.5'), new MockClock('2026-12-22 08:00:00', 'America/Toronto'));
        $before = new Series([new Measurement(100, 1, 0, 1)]);
        $after = new Series([new Measurement(200, 1, 2048, 2, 16)]);
        $report->add(new Result(new Variant('f', 'A\\B', 'benchÉ', 'a/b', 1, 1, 0, ['g']), $after, 2, false), new Comparison($before, $after));
        $report->add(new Failure('<f>', "broken \xFF"));
        $report->add($this->measured('C', 'benchNew', [100]));

        $written = $output->fetch();
        self::assertSame('', $written);

        $report->finish();
        $json = $output->fetch();

        self::assertStringContainsString("\n    \"date\": \"2026-12-22T13:00:00+00:00\"", $json);
        self::assertStringContainsString('benchÉ (a/b)', $json);
        self::assertStringContainsString('<f>', $json);

        $read = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($read);
        self::assertSame('mac', $read['machine']);
        self::assertSame('PHP 8.5', $read['environment']);
        self::assertSame(['time' => 'nanoseconds per revolution', 'memory' => 'bytes', 'queries' => 'per revolution', 'change' => 'percent'], $read['units']);
        self::assertSame([['subject' => '<f>', 'message' => "broken \u{FFFD}"]], $read['failures']);
        self::assertIsArray($read['results']);
        self::assertSame(['array', 'null'], array_map(get_debug_type(...), array_column($read['results'], 'comparison')));
        self::assertEquals([
            'subject' => 'A\\B::benchÉ (a/b)', 'revolutions' => 1, 'warmup' => 0, 'groups' => ['g'], 'mode' => 200, 'mean' => 200,
            'relativeDeviation' => 0, 'stable' => false, 'attempts' => 2, 'times' => [200], 'peakMemory' => 2048, 'queries' => 2,
            'retainedMemory' => 16,
            'comparison' => ['baselineMode' => 100, 'baselineQueries' => 1, 'change' => 100, 'pValue' => 1, 'verdict' => 'too few iterations', 'regression' => true],
        ], $read['results'][0]);
    }

    /**
     * @param list<int> $times
     */
    private function measured(string $class, string $method, array $times, string $set = '', bool $stable = true, ?Measurement $measurement = null): Result
    {
        $series = $measurement instanceof Measurement ? new Series([$measurement]) : $this->series($times);

        return new Result(new Variant('f', $class, $method, $set, 10, \count($times)), $series, 3, $stable);
    }

    /**
     * @param list<int> $times
     */
    private function series(array $times): Series
    {
        return new Series(array_map(static fn (int $time): Measurement => new Measurement($time, 1, 1024), $times));
    }
}
