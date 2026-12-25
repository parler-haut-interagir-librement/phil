<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps each line logged, with its level and its context.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string, array<array-key, mixed>}> */
    public array $records = [];

    /**
     * @param ?Closure(): void $onFirst work to run once the first line is kept
     */
    public function __construct(
        private readonly ?Closure $onFirst = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, (string) $message, $context];

        if (1 === \count($this->records)) {
            $this->onFirst?->__invoke();
        }
    }
}
