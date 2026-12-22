<?php

declare(strict_types=1);

namespace Phil\Bench\Exception;

use LogicException;

/**
 * A benchmark class that cannot be measured as it is written.
 */
final class InvalidBenchmark extends LogicException implements BenchExceptionInterface
{
}
