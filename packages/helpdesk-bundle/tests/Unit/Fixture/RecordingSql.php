<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps the SQL of every query and statement the logging middleware of DBAL reports, in order.
 */
final class RecordingSql extends AbstractLogger
{
    /** @var list<string> */
    public array $statements = [];

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (\is_string($context['sql'] ?? null)) {
            $this->statements[] = $context['sql'];
        }
    }
}
