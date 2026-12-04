<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit\Fixture;

use Doctrine\DBAL\ParameterType;
use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger for the Doctrine logging middleware that keeps, for each statement, the start of its SQL and the names of the
 * types its values were bound with.
 */
final class StatementTypes extends AbstractLogger
{
    /**
     * @var list<array{string, list<string>}>
     */
    public array $statements = [];

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $sql = $context['sql'] ?? null;
        $types = $context['types'] ?? null;

        if (!\is_string($sql) || !\is_array($types)) {
            return;
        }

        $names = [];

        foreach ($types as $type) {
            if ($type instanceof ParameterType) {
                $names[] = $type->name;
            }
        }

        $this->statements[] = [substr($sql, 0, 12), $names];
    }
}
