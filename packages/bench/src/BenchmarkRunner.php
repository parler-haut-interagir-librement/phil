<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Contract\Worker;
use Throwable;

/**
 * Measures the variants of the files one after the other, and yields each result as soon as it is known.
 */
final readonly class BenchmarkRunner
{
    public function __construct(private Worker $worker)
    {
    }

    /**
     * @param iterable<string> $files
     *
     * @return iterable<Result|Failure>
     */
    public function run(iterable $files, RunSettings $settings = new RunSettings()): iterable
    {
        foreach ($files as $file) {
            try {
                $variants = $this->worker->describe($file);
            } catch (Throwable $error) {
                yield new Failure($file, $error->getMessage());

                continue;
            }

            foreach ($variants as $variant) {
                if ($settings->accepts($variant)) {
                    yield $this->measure($settings->applyTo($variant), $settings);
                }
            }
        }
    }

    /**
     * Measures one variant, whose settings are final: those of the run are not applied to it.
     *
     * An unstable series is measured again whole: replacing its outliers alone would make the machine look calmer than
     * it was, and bias a statistical test on the times.
     */
    public function measure(Variant $variant, RunSettings $settings): Result|Failure
    {
        $attempts = 0;
        $steadiest = null;

        try {
            do {
                $series = $this->series($variant);
                ++$attempts;

                if (!$steadiest instanceof Series || $series->relativeDeviation() < $steadiest->relativeDeviation()) {
                    $steadiest = $series;
                }

                $stable = $steadiest->relativeDeviation() <= $settings->threshold;
            } while (!$stable && $attempts <= $settings->retries);
        } catch (Throwable $throwable) {
            return new Failure($variant->name(), $throwable->getMessage());
        }

        return new Result($variant, $steadiest, $attempts, $stable);
    }

    private function series(Variant $variant): Series
    {
        $measurements = [];

        for ($iteration = 0; $iteration < $variant->iterations; ++$iteration) {
            $measurements[] = $this->worker->measure($variant);
        }

        return new Series($measurements);
    }
}
