<?php

declare(strict_types=1);

namespace Phil\CircuitBreakerBundle\Tests\Unit\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string, array<array-key, mixed>}> */
    public array $logs = [];

    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logs[] = [$level, (string) $message, $context];
    }
}
