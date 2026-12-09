<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Database;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;

/**
 * The register of anonymizations in `phil_privacy_anonymization`, through DBAL: one row per line, its instants in UTC.
 */
final readonly class DbalAnonymizationRegister implements AnonymizationRegister
{
    private const string COLUMNS = 'id, information, purposes, supervisor, techniques, analysed_at, reassessed_at, next_reassessment_at, recorded_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(AnonymizationEntry $entry): void
    {
        $values = [
            'information' => $entry->information,
            'purposes' => $entry->purposes,
            'supervisor' => $entry->supervisor,
            'techniques' => $entry->techniques,
            'analysed_at' => UtcMoments::optionalText($this->connection, $entry->analysedAt),
            'reassessed_at' => UtcMoments::optionalText($this->connection, $entry->reassessedAt),
            'next_reassessment_at' => UtcMoments::optionalText($this->connection, $entry->nextReassessmentAt),
            'recorded_at' => UtcMoments::text($this->connection, $entry->recordedAt),
        ];
        $where = ['id' => $entry->id];

        if (0 < $this->connection->update(PrivacyTables::ANONYMIZATIONS, $values, $where)) {
            return;
        }

        try {
            $this->connection->insert(PrivacyTables::ANONYMIZATIONS, $where + $values);
        } catch (UniqueConstraintViolationException) {
            // The row was there with the same values, which some databases do not count as updated.
            $this->connection->update(PrivacyTables::ANONYMIZATIONS, $values, $where);
        }
    }

    #[Override]
    public function find(string $id): ?AnonymizationEntry
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.PrivacyTables::ANONYMIZATIONS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->entry($row);
    }

    #[Override]
    public function all(): array
    {
        return array_map($this->entry(...), $this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM '.PrivacyTables::ANONYMIZATIONS.' ORDER BY recorded_at, id'));
    }

    #[Override]
    public function dueBy(DateTimeImmutable $moment): array
    {
        return array_map($this->entry(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.PrivacyTables::ANONYMIZATIONS.' WHERE next_reassessment_at <= ? ORDER BY next_reassessment_at, id',
            [UtcMoments::text($this->connection, $moment)],
        ));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entry(array $row): AnonymizationEntry
    {
        return new AnonymizationEntry(
            $this->string($row['id']),
            $this->string($row['information']),
            $this->string($row['purposes']),
            $this->string($row['supervisor']),
            $this->string($row['techniques']),
            UtcMoments::readOptional($this->connection, $row['analysed_at'], 'analysed_at'),
            UtcMoments::readOptional($this->connection, $row['reassessed_at'], 'reassessed_at'),
            UtcMoments::readOptional($this->connection, $row['next_reassessment_at'], 'next_reassessment_at'),
            UtcMoments::read($this->connection, $row['recorded_at'], 'recorded_at'),
        );
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
