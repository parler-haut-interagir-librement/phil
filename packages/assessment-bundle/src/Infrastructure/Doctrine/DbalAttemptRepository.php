<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Format\AttemptFormat;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;

/**
 * The attempts through Doctrine DBAL, each as the fields of the stored attempt, with its assessment, person, deadline,
 * end and revision apart. A write is conditional on the revision read — `… WHERE id = ? AND revision = ?` —, which the
 * database runs atomically: of two requests that change the same attempt at once, the second is told and reads again.
 * An insert carries the number of the attempt among the person's, unique with the assessment and the person: of two
 * requests that start an attempt at once, the second meets the key, is told, and reads again.
 */
final readonly class DbalAttemptRepository implements AttemptRepository
{
    private const array TYPES = [
        'revision' => Types::INTEGER,
        'state' => Types::TEXT,
        'started_at' => Types::DATETIME_UTC_IMMUTABLE,
        'deadline' => Types::DATETIME_UTC_IMMUTABLE,
        'ended_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(Attempt $attempt, int $sequence): bool
    {
        try {
            $this->connection->insert(AssessmentTables::ATTEMPTS, [
                'id' => $attempt->id,
                'assessment_id' => $attempt->assessment,
                'person' => $attempt->person,
                'sequence' => $sequence,
                'revision' => 1,
                ...$this->columns($attempt),
            ], [...self::TYPES, 'sequence' => Types::INTEGER]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function update(Attempt $attempt, int $revision): bool
    {
        return 1 === $this->connection->update(
            AssessmentTables::ATTEMPTS,
            ['revision' => $revision + 1, ...$this->columns($attempt)],
            ['id' => $attempt->id, 'revision' => $revision],
            [...self::TYPES, 'id' => Types::STRING],
        );
    }

    #[Override]
    public function find(string $id): ?StoredAttempt
    {
        $row = $this->connection->fetchAssociative('SELECT state, revision FROM '.AssessmentTables::ATTEMPTS.' WHERE id = ?', [$id]);

        return false === $row ? null : new StoredAttempt(AttemptFormat::fromArray(Json::decode($row['state'])), Json::int($row['revision']));
    }

    #[Override]
    public function of(string $assessment, string $person): array
    {
        return $this->attempts('SELECT state FROM '.AssessmentTables::ATTEMPTS.' WHERE assessment_id = ? AND person = ? ORDER BY started_at DESC, id DESC', [$assessment, $person]);
    }

    #[Override]
    public function ended(string $assessment, int $limit = 500): array
    {
        return $this->attempts(
            'SELECT state FROM '.AssessmentTables::ATTEMPTS.' WHERE assessment_id = ? AND ended_at IS NOT NULL ORDER BY ended_at DESC, id DESC LIMIT ?',
            [$assessment, max(1, min($limit, 5000))],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    #[Override]
    public function ofPerson(string $person): array
    {
        return $this->attempts('SELECT state FROM '.AssessmentTables::ATTEMPTS.' WHERE person = ? ORDER BY started_at, id', [$person]);
    }

    #[Override]
    public function eraseOfPerson(string $person): void
    {
        $this->connection->delete(AssessmentTables::ATTEMPTS, ['person' => $person]);
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(Attempt $attempt): array
    {
        return [
            'state' => Json::encode(AttemptFormat::toArray($attempt)),
            'started_at' => $attempt->startedAt,
            'deadline' => $attempt->deadline,
            'ended_at' => $attempt->endedAt,
            'end_reason' => $attempt->endReason?->value,
        ];
    }

    /**
     * @param list<mixed>         $parameters
     * @param list<ParameterType> $types
     *
     * @return list<Attempt>
     */
    private function attempts(string $sql, array $parameters, array $types = []): array
    {
        return array_map(static fn (mixed $state): Attempt => AttemptFormat::fromArray(Json::decode($state)), $this->connection->fetchFirstColumn($sql, $parameters, $types));
    }
}
