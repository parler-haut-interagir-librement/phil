<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that only keeps what it was given: the level, the message and its context.
 */
final class RecordedLogs extends AbstractLogger
{
    /** @var list<array{mixed, string, array<array-key, mixed>}> */
    public array $records = [];

    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, (string) $message, $context];
    }
}
