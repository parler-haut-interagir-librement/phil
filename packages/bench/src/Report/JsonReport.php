<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

use DateTimeInterface;
use DateTimeZone;
use Override;
use Phil\Bench\Comparison;
use Phil\Bench\Contract\Report;
use Phil\Bench\Failure;
use Phil\Bench\Result;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * One JSON document for the run, to keep beside a decision or to read from a script.
 */
final class JsonReport implements Report
{
    /** @var list<array<string, mixed>> */
    private array $results = [];

    /** @var list<Failure> */
    private array $failures = [];

    public function __construct(private readonly OutputInterface $output, private readonly Environment $environment, private readonly ClockInterface $clock = new Clock())
    {
    }

    #[Override]
    public function add(Result|Failure $outcome, ?Comparison $comparison = null): void
    {
        if ($outcome instanceof Failure) {
            $this->failures[] = $outcome;

            return;
        }

        $series = $outcome->series;
        $this->results[] = [
            'subject' => $outcome->variant->name(),
            'revolutions' => $outcome->variant->revolutions,
            'warmup' => $outcome->variant->warmup,
            'groups' => $outcome->variant->groups,
            'mode' => $series->mode(),
            'mean' => $series->mean(),
            'relativeDeviation' => $series->relativeDeviation(),
            'stable' => $outcome->stable,
            'attempts' => $outcome->attempts,
            'times' => $series->times(),
            'peakMemory' => $series->peakMemory(),
            'queries' => $series->queries(),
            'retainedMemory' => $series->retainedMemory(),
            'comparison' => $comparison instanceof Comparison ? [
                'baselineMode' => $comparison->baseline->mode(),
                'baselineQueries' => $comparison->baseline->queries(),
                'change' => $comparison->change,
                'pValue' => $comparison->pValue,
                'verdict' => $comparison->verdict,
                'regression' => $comparison->isRegression(),
            ] : null,
        ];
    }

    #[Override]
    public function finish(): void
    {
        $this->output->writeln(json_encode([
            'date' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM),
            'machine' => $this->environment->machine,
            'environment' => $this->environment->description,
            'units' => ['time' => 'nanoseconds per revolution', 'memory' => 'bytes', 'queries' => 'per revolution', 'change' => 'percent'],
            'results' => $this->results,
            'failures' => $this->failures,
        ], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
    }
}
