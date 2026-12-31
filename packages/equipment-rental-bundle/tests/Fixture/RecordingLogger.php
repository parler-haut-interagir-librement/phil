<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Fixture;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps what it is told, and the statements of a connection it listens to.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array<array-key, mixed>> */
    public array $contexts = [];

    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->contexts[] = $context;
    }

    /**
     * The statements that start by one of the words given, and their parameters, since the last call.
     *
     * @return list<array{string, list<mixed>}>
     *
     * @phpstan-impure
     */
    public function statements(string ...$words): array
    {
        $found = [];

        foreach ($this->contexts as $context) {
            $sql = $context['sql'] ?? null;

            if (\is_string($sql) && array_any($words, static fn (string $word): bool => str_starts_with($sql, $word))) {
                $found[] = [$sql, \is_array($context['params'] ?? null) ? array_values($context['params']) : []];
            }
        }

        $this->contexts = [];

        return $found;
    }
}
