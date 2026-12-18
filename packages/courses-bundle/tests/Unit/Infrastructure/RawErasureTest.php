<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Infrastructure;

use Phil\CoursesBundle\Domain\Model\Assignment;
use Phil\CoursesBundle\Domain\Training\AssigneeKind;
use Phil\CoursesBundle\Domain\ValueObject\AssignmentId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalAssignmentRepository;
use Phil\CoursesBundle\Infrastructure\Privacy\PathsPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\TrainingPrivacy;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The erasures of a learner on the tables of the courses, read in the raw rows.
 */
#[CoversClass(PathsPrivacy::class)]
#[CoversClass(TrainingPrivacy::class)]
#[CoversClass(DbalAssignmentRepository::class)]
final class RawErasureTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheErasureOfThePathsLeavesNoEnrollmentOfTheLearner(): void
    {
        $store = new Store();
        $path = $store->paths->create('Sailing');
        $store->paths->enroll($path->id, LearnerId::of('ada-learner'));
        $store->paths->enroll($path->id, LearnerId::of('grace'));

        self::assertErasureLeavesNoPersonalValue(
            $store->connection,
            new PathsPrivacy($store->pathStore),
            DataSubject::fromString('ada-learner'),
            PersonalColumns::named(CourseTables::PATH_ENROLLMENT, CourseTables::PATH_ENROLLMENT, ['learner'], ['learner' => 'ada-learner']),
        );
        self::assertSame(['grace'], $store->connection->fetchFirstColumn('SELECT learner FROM '.CourseTables::PATH_ENROLLMENT));
    }

    /**
     * An assignment made to the learner alone names them: it goes with their obligations, or the next run would give
     * them one again. The assignments they made only lose their name.
     */
    public function testTheErasureOfTheTrainingLeavesNothingOfTheLearner(): void
    {
        $store = new Store();
        $course = $store->courses->create('Fire safety');
        $due = $store->clock->now()->modify('+30 days');
        $store->assignments->assign($course->id, AssigneeKind::Learner, 'ada-learner', $due, by: LearnerId::of('grace'));
        $store->assignments->assign($course->id, AssigneeKind::Learner, 'grace', $due, by: LearnerId::of('ada-learner'));

        $learner = ['learner' => 'ada-learner'];

        self::assertErasureLeavesNoPersonalValue(
            $store->connection,
            new TrainingPrivacy($store->assignmentStore, $store->transcriptStore),
            DataSubject::fromString('ada-learner'),
            PersonalColumns::named(CourseTables::OBLIGATION, CourseTables::OBLIGATION, ['learner'], $learner),
            PersonalColumns::named(CourseTables::ASSIGNMENT, CourseTables::ASSIGNMENT, ['assignee'], ['kind' => 'learner', 'assignee' => 'ada-learner']),
            PersonalColumns::named(CourseTables::ASSIGNMENT, CourseTables::ASSIGNMENT, ['assigned_by'], ['assigned_by' => 'ada-learner']),
        );
        self::assertSame([['grace', null]], $store->connection->fetchAllNumeric('SELECT assignee, assigned_by FROM '.CourseTables::ASSIGNMENT));
        self::assertSame(['grace'], $store->connection->fetchFirstColumn('SELECT learner FROM '.CourseTables::OBLIGATION));
    }

    /**
     * A group or a unit may bear the learner's identifier: its assignment is not theirs, and stays with its signature.
     */
    public function testTheErasureLeavesTheAssignmentsOfOthers(): void
    {
        $store = new Store();
        $course = $store->courses->create('Fire safety');
        $due = $store->clock->now()->modify('+30 days');
        $group = new Assignment(AssignmentId::of('group'), $course->id, AssigneeKind::Group, 'ada-learner', $due, $store->clock->now(), null, LearnerId::of('olga'));
        $store->assignmentStore->save($group);

        new TrainingPrivacy($store->assignmentStore, $store->transcriptStore)->erase(DataSubject::fromString('ada-learner'));

        self::assertSame([['group', 'ada-learner', 'olga']], $store->connection->fetchAllNumeric('SELECT kind, assignee, assigned_by FROM '.CourseTables::ASSIGNMENT));
    }
}
