<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> what could not be done */
    public array $failures = [];

    /** @var list<array<array-key, mixed>> */
    public array $contexts = [];

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $what = $context['what'] ?? null;
        $this->failures[] = \is_string($what) ? $what : (string) $message;
        $this->contexts[] = $context;
    }

    public function lastException(): ?Throwable
    {
        $exception = ($this->contexts[array_key_last($this->contexts) ?? 0] ?? [])['exception'] ?? null;

        return $exception instanceof Throwable ? $exception : null;
    }
}
