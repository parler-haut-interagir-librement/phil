<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Fixture;

use Override;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Measurement;
use Phil\Bench\Variant;
use Phil\Bench\Worker\InProcessWorker;

/**
 * Describes the real files, and measures nothing: it keeps the iterations each call belongs to.
 */
final class CountingWorker implements Worker
{
    /** @var list<int> */
    public array $iterations = [];

    #[Override]
    public function describe(string $file): array
    {
        return new InProcessWorker()->describe($file);
    }

    #[Override]
    public function measure(Variant $variant): Measurement
    {
        $this->iterations[] = $variant->iterations;

        return new Measurement(1, 1, 0);
    }
}
