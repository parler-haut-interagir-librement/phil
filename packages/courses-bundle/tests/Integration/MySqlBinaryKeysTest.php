<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Integration;

use Override;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalAssignmentRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalCatalogueRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalLearningRecordStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(CourseTables::class)]
#[CoversClass(DbalAssignmentRepository::class)]
#[CoversClass(DbalCatalogueRepository::class)]
#[CoversClass(DbalLearningRecordStore::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $binary = [];

        foreach ($this->migrated()->connection->fetchAllNumeric("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'phil\\_course%' AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar'") as $row) {
            $binary[] = implode('.', array_map(static fn (mixed $name): string => \is_string($name) ? $name : '', $row));
        }

        sort($binary);

        self::assertSame([
            'phil_course_assignment.assigned_by',
            'phil_course_assignment.assignee',
            'phil_course_catalogue.unit',
            'phil_course_enrollment.learner',
            'phil_course_obligation.learner',
            'phil_course_path_enrollment.learner',
            'phil_course_retry.decided_by',
            'phil_course_scorm_attempt.activity_id',
            'phil_course_scorm_attempt.enrollment_id',
            'phil_course_scorm_attempt.id',
            'phil_course_scorm_data.attempt_id',
            'phil_course_state.state_id',
            'phil_course_transcript.learner',
        ], $binary);
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
