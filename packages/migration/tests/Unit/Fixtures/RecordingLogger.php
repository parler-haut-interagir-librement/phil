<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * A logger that keeps each record as its level and its message, the context written in it, and the exceptions apart.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $logged = [];

    /** @var list<Throwable> */
    public array $exceptions = [];

    /**
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $written = [];

        foreach ($context as $name => $value) {
            if (\is_scalar($value)) {
                $written['{'.$name.'}'] = (string) $value;
            } elseif ($value instanceof Throwable) {
                $this->exceptions[] = $value;
            }
        }

        $this->logged[] = \sprintf('%s %s', \is_string($level) ? $level : '', strtr((string) $message, $written));
    }
}
