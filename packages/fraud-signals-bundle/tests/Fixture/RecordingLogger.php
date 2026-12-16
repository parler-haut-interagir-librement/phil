<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that keeps what it is given, for the tests to read.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string|Stringable, array<mixed>}> */
    public array $records = [];

    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, $message, $context];
    }
}
