<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that records each entry: its level, its message and its context.
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * @var list<array{mixed, string, array<array-key, mixed>}>
     */
    public array $logs = [];

    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->logs[] = [$level, (string) $message, $context];
    }
}
