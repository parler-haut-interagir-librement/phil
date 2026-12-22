<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Statistics;

/**
 * The mode is estimated once per series, and its cost grows with the number of iterations.
 */
#[Groups('bench')]
final class StatisticsBench
{
    /**
     * @param array{times: non-empty-list<float>} $parameters
     */
    #[Revs(20)]
    #[ParamProviders('series')]
    public function benchMode(array $parameters): void
    {
        Statistics::mode($parameters['times']);
    }

    /**
     * @return iterable<string, array{times: non-empty-list<float>}>
     */
    public static function series(): iterable
    {
        foreach ([5, 50] as $count) {
            yield $count.' iterations' => ['times' => array_map(static fn (int $n): float => 100 + sin($n), range(1, $count))];
        }
    }
}
