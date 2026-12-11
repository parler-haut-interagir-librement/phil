<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Format\AssessmentFormat;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Psr\Clock\ClockInterface;

/**
 * The assessments, as the fields of the exchange format, and the accommodations of their people, through Doctrine DBAL.
 * Saving an assessment replaces it: the attempts already started keep what they started with.
 */
final readonly class DbalAssessmentRepository implements AssessmentRepository
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function find(string $id): ?Assessment
    {
        $row = $this->connection->fetchOne('SELECT definition FROM '.AssessmentTables::ASSESSMENTS.' WHERE assessment_id = ?', [$id]);

        return false === $row ? null : AssessmentFormat::fromArray(Json::decode($row), 'stored assessment');
    }

    #[Override]
    public function save(Assessment $assessment): void
    {
        $row = ['definition' => Json::encode(AssessmentFormat::toArray($assessment)), 'updated_at' => $this->clock->now()];
        $types = ['definition' => Types::TEXT, 'updated_at' => Types::DATETIME_UTC_IMMUTABLE];

        $this->connection->transactional(static function (Connection $connection) use ($assessment, $row, $types): void {
            if (0 === $connection->update(AssessmentTables::ASSESSMENTS, $row, ['assessment_id' => $assessment->id], $types)) {
                $connection->insert(AssessmentTables::ASSESSMENTS, ['assessment_id' => $assessment->id, ...$row], $types);
            }
        });
    }

    #[Override]
    public function all(): array
    {
        return array_map(
            static fn (mixed $row): Assessment => AssessmentFormat::fromArray(Json::decode($row), 'stored assessment'),
            $this->connection->fetchFirstColumn('SELECT definition FROM '.AssessmentTables::ASSESSMENTS.' ORDER BY assessment_id'),
        );
    }

    #[Override]
    public function accommodation(string $assessment, string $person): ?Accommodation
    {
        $row = $this->connection->fetchAssociative('SELECT extra_seconds, extra_tries FROM '.AssessmentTables::ACCOMMODATIONS.' WHERE assessment_id = ? AND person = ?', [$assessment, $person]);

        return false === $row ? null : new Accommodation($person, Json::int($row['extra_seconds']), Json::int($row['extra_tries']));
    }

    #[Override]
    public function saveAccommodation(string $assessment, Accommodation $accommodation): void
    {
        $values = ['extra_seconds' => $accommodation->extraSeconds, 'extra_tries' => $accommodation->extraTries];
        $types = ['extra_seconds' => Types::INTEGER, 'extra_tries' => Types::INTEGER];

        $this->connection->transactional(static function (Connection $connection) use ($assessment, $accommodation, $values, $types): void {
            $key = ['assessment_id' => $assessment, 'person' => $accommodation->person];

            if (0 === $connection->update(AssessmentTables::ACCOMMODATIONS, $values, $key, $types)) {
                $connection->insert(AssessmentTables::ACCOMMODATIONS, [...$key, ...$values], $types);
            }
        });
    }

    #[Override]
    public function accommodations(string $assessment): array
    {
        $accommodations = [];

        foreach ($this->connection->fetchAllAssociative('SELECT person, extra_seconds, extra_tries FROM '.AssessmentTables::ACCOMMODATIONS.' WHERE assessment_id = ? ORDER BY person', [$assessment]) as $row) {
            $accommodations[] = new Accommodation(Json::string($row['person']), Json::int($row['extra_seconds']), Json::int($row['extra_tries']));
        }

        return $accommodations;
    }

    #[Override]
    public function accommodationsOf(string $person): array
    {
        $accommodations = [];

        foreach ($this->connection->fetchAllAssociative('SELECT assessment_id, extra_seconds, extra_tries FROM '.AssessmentTables::ACCOMMODATIONS.' WHERE person = ? ORDER BY assessment_id', [$person]) as $row) {
            $accommodations[Json::string($row['assessment_id'])] = new Accommodation($person, Json::int($row['extra_seconds']), Json::int($row['extra_tries']));
        }

        return $accommodations;
    }

    #[Override]
    public function eraseAccommodationsOf(string $person): void
    {
        $this->connection->delete(AssessmentTables::ACCOMMODATIONS, ['person' => $person]);
    }
}
