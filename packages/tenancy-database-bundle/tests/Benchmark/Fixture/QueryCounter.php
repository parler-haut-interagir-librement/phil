<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Counts the statements that DBAL's logging middleware announces.
 */
final class QueryCounter extends AbstractLogger
{
    public int $queries = 0;

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (str_starts_with((string) $message, 'Executing')) {
            ++$this->queries;
        }
    }
}
