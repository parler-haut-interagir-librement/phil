<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that keeps what it is given, for the tests to read.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string|Stringable, array<mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, $message, $context];
    }
}
