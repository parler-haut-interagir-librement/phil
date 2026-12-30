<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\CoursesBundle\Domain\Contract\EnrollmentRepository;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\Progress;
use Phil\CoursesBundle\Domain\ValueObject\ActivityId;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\EnrollmentId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Domain\ValueObject\Score;

/**
 * The enrollments and the progress through DBAL.
 */
final readonly class DbalEnrollmentRepository implements EnrollmentRepository
{
    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    #[Override]
    public function add(Enrollment $enrollment): void
    {
        $this->connection->insert(CourseTables::ENROLLMENT, [
            'id' => $enrollment->id->value,
            'course_id' => $enrollment->course->value,
            'learner' => $enrollment->learner->value,
            'registration' => $enrollment->registration,
            'enrolled_at' => $enrollment->enrolledAt,
            'completed_at' => $enrollment->completedAt,
            'cycle' => $enrollment->cycle,
        ], ['enrolled_at' => Types::DATETIME_UTC_IMMUTABLE, 'completed_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function save(Enrollment $enrollment): void
    {
        $this->connection->executeStatement(
            'UPDATE '.CourseTables::ENROLLMENT.' SET completed_at = ? WHERE id = ? AND COALESCE(cycle, 1) = ?',
            [$enrollment->completedAt, $enrollment->id->value, $enrollment->cycle],
            [Types::DATETIME_UTC_IMMUTABLE, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    #[Override]
    public function restart(Enrollment $enrollment): bool
    {
        return $this->connection->transactional(function () use ($enrollment): bool {
            $restarted = 1 === (int) $this->connection->executeStatement(
                'UPDATE '.CourseTables::ENROLLMENT.' SET completed_at = NULL, cycle = ? WHERE id = ? AND completed_at IS NOT NULL AND COALESCE(cycle, 1) = ?',
                [$enrollment->cycle + 1, $enrollment->id->value, $enrollment->cycle],
                [ParameterType::INTEGER, ParameterType::STRING, ParameterType::INTEGER],
            );

            if ($restarted) {
                $this->connection->delete(CourseTables::PROGRESS, ['enrollment_id' => $enrollment->id->value]);
                $this->connection->delete(CourseTables::SATISFACTION, ['enrollment_id' => $enrollment->id->value]);
            }

            return $restarted;
        });
    }

    #[Override]
    public function removeOf(LearnerId $learner): void
    {
        $this->connection->transactional(function () use ($learner): void {
            // Locked first, as every write under an enrollment locks it: one that runs is waited for, and finds it gone after.
            $rows = $this->connection->fetchAllAssociative('SELECT id, registration FROM '.CourseTables::ENROLLMENT.' WHERE learner = ?'.$this->rows->forUpdate(), [$learner->value]);
            $enrollments = array_column($rows, 'id');
            $registrations = array_column($rows, 'registration');
            $attempts = $this->connection->fetchFirstColumn('SELECT id FROM '.CourseTables::SCORM_ATTEMPT.' WHERE enrollment_id IN (?)'.$this->rows->forUpdate(), [$enrollments], [ArrayParameterType::STRING]);

            foreach ([
                [CourseTables::SCORM_DATA, 'attempt_id', $attempts],
                [CourseTables::SCORM_ATTEMPT, 'enrollment_id', $enrollments],
                [CourseTables::SESSION, 'enrollment_id', $enrollments],
                [CourseTables::STATEMENT, 'registration', $registrations],
                [CourseTables::STATE, 'registration', $registrations],
                [CourseTables::RETRY, 'enrollment_id', $enrollments],
                [CourseTables::SATISFACTION, 'enrollment_id', $enrollments],
                [CourseTables::IMPORTED_RESULT, 'enrollment_id', $enrollments],
                [CourseTables::PROGRESS, 'enrollment_id', $enrollments],
                [CourseTables::ENROLLMENT, 'id', $enrollments],
            ] as [$table, $column, $values]) {
                $this->connection->executeStatement('DELETE FROM '.$table.' WHERE '.$column.' IN (?)', [$values], [ArrayParameterType::STRING]);
            }
        });
    }

    #[Override]
    public function find(EnrollmentId $id): ?Enrollment
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.CourseTables::ENROLLMENT.' WHERE id = ?', [$id->value]);

        return false === $row ? null : $this->enrollment($row);
    }

    #[Override]
    public function findFor(CourseId $course, LearnerId $learner): ?Enrollment
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.CourseTables::ENROLLMENT.' WHERE course_id = ? AND learner = ?', [$course->value, $learner->value]);

        return false === $row ? null : $this->enrollment($row);
    }

    #[Override]
    public function ofLearner(LearnerId $learner): array
    {
        return array_map($this->enrollment(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM '.CourseTables::ENROLLMENT.' WHERE learner = ? ORDER BY enrolled_at DESC, id DESC',
            [$learner->value],
        ));
    }

    #[Override]
    public function progress(EnrollmentId $enrollment, ActivityId $activity): ?Progress
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.CourseTables::PROGRESS.' WHERE enrollment_id = ? AND activity_id = ?', [$enrollment->value, $activity->value]);

        return false === $row ? null : $this->progressOf($row);
    }

    #[Override]
    public function progresses(EnrollmentId $enrollment): array
    {
        $progresses = [];

        foreach ($this->connection->fetchAllAssociative('SELECT * FROM '.CourseTables::PROGRESS.' WHERE enrollment_id = ?', [$enrollment->value]) as $row) {
            $progress = $this->progressOf($row);
            $progresses[$progress->activity->value] = $progress;
        }

        return $progresses;
    }

    #[Override]
    public function satisfactions(EnrollmentId $enrollment): array
    {
        return array_map(Rows::text(...), $this->connection->fetchFirstColumn('SELECT subject_id FROM '.CourseTables::SATISFACTION.' WHERE enrollment_id = ? ORDER BY satisfied_at, subject_id', [$enrollment->value]));
    }

    #[Override]
    public function claimSatisfaction(EnrollmentId $enrollment, string $subject, string $statement, DateTimeImmutable $at): bool
    {
        return $this->claim($enrollment, CourseTables::SATISFACTION, ['subject_id' => $subject, 'statement_id' => $statement, 'satisfied_at' => $at], ['satisfied_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function releaseSatisfaction(EnrollmentId $enrollment, string $subject): void
    {
        $this->connection->delete(CourseTables::SATISFACTION, ['enrollment_id' => $enrollment->value, 'subject_id' => $subject]);
    }

    #[Override]
    public function claimImport(EnrollmentId $enrollment, string $result, DateTimeImmutable $at): bool
    {
        return $this->claim($enrollment, CourseTables::IMPORTED_RESULT, ['result' => $result, 'imported_at' => $at], ['imported_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function releaseImport(EnrollmentId $enrollment, string $result): void
    {
        $this->connection->delete(CourseTables::IMPORTED_RESULT, ['enrollment_id' => $enrollment->value, 'result' => $result]);
    }

    #[Override]
    public function saveProgress(Progress $progress): void
    {
        $this->under($progress->enrollment, fn () => $this->rows->put(CourseTables::PROGRESS, ['enrollment_id' => $progress->enrollment->value, 'activity_id' => $progress->activity->value], [
            'completed' => $progress->completed,
            'success' => $progress->success,
            'waived' => $progress->waived,
            'score' => $progress->score?->scaled,
            'failures' => $progress->failures,
            'extra_tries' => $progress->extraTries,
            'started_at' => $progress->startedAt,
            'satisfied_at' => $progress->satisfiedAt,
            'updated_at' => $progress->updatedAt,
        ], [
            'completed' => Types::BOOLEAN,
            'success' => Types::BOOLEAN,
            'waived' => Types::BOOLEAN,
            'started_at' => Types::DATETIME_UTC_IMMUTABLE,
            'satisfied_at' => Types::DATETIME_UTC_IMMUTABLE,
            'updated_at' => Types::DATETIME_UTC_IMMUTABLE,
        ]));
    }

    /**
     * Inserts a row that notes something once for the enrollment: says whether it did.
     *
     * @param non-empty-string      $table
     * @param array<string, mixed>  $values
     * @param array<string, string> $types
     */
    private function claim(EnrollmentId $enrollment, string $table, array $values, array $types): bool
    {
        try {
            return $this->under($enrollment, fn (): int|string => $this->connection->insert($table, ['enrollment_id' => $enrollment->value] + $values, $types));
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Runs one write under the lock of the enrollment's row; false, and no write, when the enrollment is erased.
     *
     * @param Closure(): mixed $write
     */
    private function under(EnrollmentId $enrollment, Closure $write): bool
    {
        return $this->connection->transactional(function () use ($enrollment, $write): bool {
            if (!$this->rows->lock(CourseTables::ENROLLMENT, $enrollment->value)) {
                return false;
            }

            $write();

            return true;
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function enrollment(array $row): Enrollment
    {
        return new Enrollment(
            EnrollmentId::of(Rows::text($row['id'])),
            CourseId::of(Rows::text($row['course_id'])),
            LearnerId::of(Rows::text($row['learner'])),
            $this->rows->requiredMoment($row['enrolled_at']),
            Rows::text($row['registration']),
            $this->rows->moment($row['completed_at']),
            max(1, Rows::int($row['cycle'])),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function progressOf(array $row): Progress
    {
        $score = Rows::nullableFloat($row['score']);

        return new Progress(
            EnrollmentId::of(Rows::text($row['enrollment_id'])),
            ActivityId::of(Rows::text($row['activity_id'])),
            $this->rows->requiredMoment($row['updated_at']),
            Rows::bool($row['completed']),
            Rows::nullableBool($row['success']),
            Rows::bool($row['waived']),
            null === $score ? null : Score::scaled(max(-1.0, min(1.0, $score))),
            Rows::int($row['failures']),
            Rows::int($row['extra_tries']),
            $this->rows->moment($row['started_at']),
            $this->rows->moment($row['satisfied_at']),
        );
    }
}
