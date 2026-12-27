<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps what is logged.
 */
final class Log extends AbstractLogger
{
    /** @var list<array{mixed, string, array<mixed>}> */
    public array $lines = [];

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = [$level, (string) $message, $context];
    }
}
