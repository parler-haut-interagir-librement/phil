<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that keeps its records, as `[level, message, context]`.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string|Stringable, array<array-key, mixed>}> */
    public array $records = [];

    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, $message, $context];
    }
}
