<?php

declare(strict_types=1);

namespace Phil\Bench\Exception;

use RuntimeException;

final class InvalidBaseline extends RuntimeException implements BenchExceptionInterface
{
}
