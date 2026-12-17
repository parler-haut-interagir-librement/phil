<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps each record, its message interpolated with its context, as a log file would hold it.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{mixed, string}> level and line */
    public array $records = [];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $replacements = [];

        foreach ($context as $key => $value) {
            $replacements['{'.$key.'}'] = \is_scalar($value) || null === $value ? (string) $value : get_debug_type($value);
        }

        $this->records[] = [$level, strtr((string) $message, $replacements).' '.json_encode($context, \JSON_THROW_ON_ERROR)];
    }

    public function text(): string
    {
        return implode("\n", array_column($this->records, 1));
    }
}
