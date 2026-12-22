<?php

declare(strict_types=1);

namespace Phil\Bench\Exception;

use RuntimeException;

/**
 * The PHP process of a benchmark ended without an answer, or answered with an error.
 */
final class WorkerFailed extends RuntimeException implements BenchExceptionInterface
{
}
