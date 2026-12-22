<?php

declare(strict_types=1);

namespace Phil\Bench\Contract;

use Phil\Bench\Measurement;
use Phil\Bench\Variant;
use Throwable;

/**
 * Loads the code of the benchmarks, to list what a file measures and to measure it once.
 */
interface Worker
{
    /**
     * @return list<Variant>
     *
     * @throws Throwable what the file throws while it loads, or an exception of this package
     */
    public function describe(string $file): array;

    /**
     * One iteration of the variant.
     *
     * @throws Throwable what the benchmark throws, or an exception of this package
     */
    public function measure(Variant $variant): Measurement;
}
