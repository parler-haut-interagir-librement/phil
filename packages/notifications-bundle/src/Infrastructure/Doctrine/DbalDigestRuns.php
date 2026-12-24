<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\NotificationsBundle\Application\Contract\DigestRuns;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;

/**
 * One row per frequency, without personal data.
 */
final readonly class DbalDigestRuns implements DigestRuns
{
    private const string TABLE = NotificationTables::DIGEST_RUNS;

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function coveredUntil(DigestFrequency $frequency): ?DateTimeImmutable
    {
        $stored = $this->connection->fetchOne(\sprintf('SELECT covered_until FROM %s WHERE frequency = ?', self::TABLE), [$frequency->value]);
        $until = false === $stored ? null : $this->connection->convertToPHPValue($stored, Types::DATETIME_UTC_IMMUTABLE);

        return $until instanceof DateTimeImmutable ? $until : null;
    }

    #[Override]
    public function record(DigestFrequency $frequency, DateTimeImmutable $coveredUntil): void
    {
        if ($this->advance($frequency, $coveredUntil) || $this->coveredUntil($frequency) instanceof DateTimeImmutable) {
            return;
        }

        try {
            // The savepoint keeps a surrounding transaction usable on PostgreSQL when the key refuses the row.
            $this->connection->transactional(static fn (Connection $connection): int|string => $connection->insert(
                self::TABLE,
                ['frequency' => $frequency->value, 'covered_until' => $coveredUntil],
                ['covered_until' => Types::DATETIME_UTC_IMMUTABLE],
            ));
        } catch (UniqueConstraintViolationException) {
            $this->advance($frequency, $coveredUntil);
        }
    }

    private function advance(DigestFrequency $frequency, DateTimeImmutable $coveredUntil): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET covered_until = ? WHERE frequency = ? AND covered_until < ?', self::TABLE),
            [$coveredUntil, $frequency->value, $coveredUntil],
            [Types::DATETIME_UTC_IMMUTABLE, ParameterType::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );
    }
}
