<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CoursesBundle\Domain\Model\Assignment;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\LaunchSession;
use Phil\CoursesBundle\Domain\Model\Progress;
use Phil\CoursesBundle\Domain\Model\RetryRequest;
use Phil\CoursesBundle\Domain\Progress\RetryDecision;
use Phil\CoursesBundle\Domain\Training\AssigneeKind;
use Phil\CoursesBundle\Domain\ValueObject\AssignmentId;
use Phil\CoursesBundle\Domain\ValueObject\LaunchSessionId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Domain\ValueObject\Outcome;
use Phil\CoursesBundle\Domain\ValueObject\RetryRequestId;
use Phil\CoursesBundle\Domain\ValueObject\Score;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalAssignmentRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalEnrollmentRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalRetryRequestRepository;
use Phil\CoursesBundle\Infrastructure\Privacy\Cmi5Privacy;
use Phil\CoursesBundle\Infrastructure\Privacy\EnrollmentsPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\PathsPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\ScormPrivacy;
use Phil\CoursesBundle\Infrastructure\Privacy\TrainingPrivacy;
use Phil\CoursesBundle\Tests\Unit\Fixture\Json;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Exception\ErasureIncomplete;
use Phil\PrivacyBundle\Application\SubjectErasure;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The erasures of a learner on the tables of the courses, read in the raw rows.
 */
#[CoversClass(PathsPrivacy::class)]
#[CoversClass(TrainingPrivacy::class)]
#[CoversClass(DbalAssignmentRepository::class)]
#[CoversClass(EnrollmentsPrivacy::class)]
#[CoversClass(DbalEnrollmentRepository::class)]
#[CoversClass(DbalRetryRequestRepository::class)]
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

    /**
     * Alone, without the modules of SCORM and cmi5: they find their records by the enrollments, and may have failed.
     */
    public function testTheErasureOfTheEnrollmentsLeavesNothingKeptUnderThem(): void
    {
        $store = new Store();
        $ada = $this->records($store, 'ada-learner');
        $grace = $this->records($store, 'grace');
        $request = $store->retryStore->ofEnrollments($grace->id)[0];
        $request->decide(RetryDecision::Granted, 'ada-learner', $store->clock->now());

        $store->retryStore->save($request);

        $before = $this->rowsOf($store, $grace);
        $privacy = new EnrollmentsPrivacy($store->enrollmentStore, $store->retryStore);

        foreach ([1, 2] as $run) {
            self::assertSame([
                CourseTables::ENROLLMENT => ErasureEffect::Deleted,
                CourseTables::PROGRESS => ErasureEffect::Deleted,
                CourseTables::SATISFACTION => ErasureEffect::Deleted,
                CourseTables::IMPORTED_RESULT => ErasureEffect::Deleted,
                CourseTables::RETRY => ErasureEffect::Redacted,
            ], $privacy->erase(DataSubject::fromString('ada-learner'))->effects, (string) $run);
        }

        self::assertSame(array_fill_keys(array_keys($before), 0), $this->rowsOf($store, $ada));
        self::assertSame($before, $this->rowsOf($store, $grace));
        self::assertNotContains(0, $before);
        self::assertSame([], $store->connection->fetchFirstColumn('SELECT learner FROM '.CourseTables::ENROLLMENT.' WHERE learner = ?', ['ada-learner']));
        self::assertSame([[RetryDecision::Granted->value, null]], $store->connection->fetchAllNumeric('SELECT decision, decided_by FROM '.CourseTables::RETRY));
        self::assertSame([], $privacy->export(DataSubject::fromString('ada-learner')));
        self::assertCount(5, $privacy->erase(DataSubject::fromString(str_repeat('x', LearnerId::MAX_LENGTH + 1)))->effects);
    }

    public function testTheErasureOfAPersonLeavesNoOrphanWhenTheModuleOfScormFails(): void
    {
        $store = new Store();
        $ada = $this->records($store, 'ada-learner');
        $broken = new class implements PersonalDataEraser {
            #[Override]
            public function module(): ModuleName
            {
                return ModuleName::fromString(ScormPrivacy::MODULE);
            }

            #[Override]
            public function erase(DataSubject $subject): never
            {
                throw new RuntimeException('The attempts cannot be erased.');
            }
        };
        $erasure = new SubjectErasure([$broken, new Cmi5Privacy($store->enrollmentStore, $store->sessionStore, $store->lrs, $store->lrs), new EnrollmentsPrivacy($store->enrollmentStore, $store->retryStore)]);

        try {
            $erasure->erase(DataSubject::fromString('ada-learner'));
            self::fail('The failure is hidden.');
        } catch (ErasureIncomplete) {
            self::assertSame([0], array_values(array_unique($this->rowsOf($store, $ada))));
        }
    }

    public function testTheEnrollmentsAreExportedWithoutWhoDecidedTheirRequests(): void
    {
        $store = new Store();
        $ada = $this->records($store, 'ada-learner');
        $this->records($store, 'grace');
        $request = $store->retryStore->ofEnrollments($ada->id)[0];
        $request->decide(RetryDecision::Refused, 'olga', $store->clock->now()->modify('+1 hour'), 'Ask again.');

        $store->retryStore->save($request);
        $privacy = new EnrollmentsPrivacy($store->enrollmentStore, $store->retryStore);

        self::assertSame(EnrollmentsPrivacy::MODULE, $privacy->module()->value);
        $export = $privacy->export(DataSubject::fromString('ada-learner'));
        self::assertSame([
            'enrollments' => [['enrollment' => $ada->id->value, 'course' => $ada->course->value, 'cycle' => 1, 'enrolled_at' => '2026-11-13T10:00:00+00:00', 'completed_at' => '2026-11-13T10:00:00+00:00']],
            'progress' => [[
                'enrollment' => $ada->id->value, 'activity' => $request->activity->value, 'completed' => true, 'success' => true, 'waived' => false, 'score' => 0.5, 'failures' => 0, 'extra_tries' => 0,
                'started_at' => '2026-11-13T10:00:00+00:00', 'satisfied_at' => '2026-11-13T10:00:00+00:00', 'updated_at' => '2026-11-13T10:00:00+00:00',
            ]],
            'second_chances' => [[
                'enrollment' => $ada->id->value, 'activity' => $request->activity->value, 'reason' => 'Ill', 'requested_at' => '2026-11-13T10:00:00+00:00',
                'decision' => 'refused', 'decided_at' => '2026-11-13T11:00:00+00:00', 'note' => 'Ask again.',
            ]],
        ], $export);
        self::assertStringNotContainsString('olga', (string) json_encode($export));
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));
        self::assertSame([], $privacy->export(DataSubject::fromString(str_repeat('x', LearnerId::MAX_LENGTH + 1))));
    }

    public function testAnEnrollmentJustBegunIsExportedWithItsPendingRequest(): void
    {
        $store = new Store();
        $course = $store->courses->create('Sailing');
        $page = $store->courses->addActivity($store->courses->addModule($course->id, 'Basics')->id, 'Knots', 'page');
        $ada = $store->enrollments->enroll($course->id, LearnerId::of('ada'));
        $store->enrollmentStore->saveProgress(new Progress($ada->id, $page->id, $store->clock->now()));
        $store->retryStore->save(new RetryRequest(RetryRequestId::generate(), $ada->id, $page->id, 'Ill', $store->clock->now()));

        $export = new EnrollmentsPrivacy($store->enrollmentStore, $store->retryStore)->export(DataSubject::fromString('ada'));

        self::assertSame([null, null, null, null, null, null], [
            Json::at($export, 'enrollments', 0, 'completed_at'), Json::at($export, 'second_chances', 0, 'decided_at'),
            Json::at($export, 'progress', 0, 'score'), Json::at($export, 'progress', 0, 'started_at'), Json::at($export, 'progress', 0, 'satisfied_at'), Json::at($export, 'progress', 0, 'success'),
        ]);
        self::assertSame(['enrollments', 'progress', 'second_chances'], array_keys($export));
    }

    public function testOnlyTheNameOfTheErasedPersonLeavesTheRequestsOfOthers(): void
    {
        $store = new Store();

        foreach (['olga' => 'grace', 'ada-learner' => 'eve'] as $by => $learner) {
            $request = $store->retryStore->ofEnrollments($this->records($store, $learner)->id)[0];
            $request->decide(RetryDecision::Granted, $by, $store->clock->now());
            $store->retryStore->save($request);
        }

        $store->retryStore->forgetDecider('ada-learner');

        self::assertSame(['olga'], $store->connection->fetchFirstColumn('SELECT decided_by FROM '.CourseTables::RETRY.' WHERE decided_by IS NOT NULL'));
    }

    /**
     * What a request that read the enrollment before its erasure writes after it.
     */
    public function testNothingIsWrittenUnderAnEnrollmentErasedMeanwhile(): void
    {
        $store = new Store();
        $ada = $this->records($store, 'ada-learner');
        $activity = $store->courses->outline($ada->course)->activities()[0]->id;
        $request = $store->retryStore->ofEnrollments($ada->id)[0];
        $now = $store->clock->now();
        $store->enrollmentStore->removeOf($ada->learner);

        $store->enrollmentStore->save($ada);
        $store->enrollmentStore->saveProgress(new Progress($ada->id, $activity, $now));
        $store->retryStore->save($request);
        $store->sessionStore->add(new LaunchSession(LaunchSessionId::generate(), $ada->id, $activity, $now, $now));
        self::assertFalse($store->enrollmentStore->claimSatisfaction($ada->id, 'block', 's1', $now));
        self::assertFalse($store->enrollmentStore->claimImport($ada->id, 'result', $now));
        self::assertFalse($store->enrollmentStore->restart($ada));

        self::assertSame([0], array_values(array_unique($this->rowsOf($store, $ada))));
    }

    /**
     * The enrollment of a learner in a course of theirs, completed, with a record in every table kept under it.
     */
    private function records(Store $store, string $learner): Enrollment
    {
        $course = $store->courses->create('Sailing');
        $module = $store->courses->addModule($course->id, 'Basics');
        $page = $store->courses->addActivity($module->id, 'Knots', 'page');
        $unit = $store->courses->addActivity($module->id, 'Symbols', 'cmi5', ['au_id' => 'https://example.org/au/'.$learner, 'url' => 'https://example.net/au/'], required: false);
        $sco = $store->courses->addActivity($module->id, 'Sails', 'scorm', ['path' => 'a.html', 'scorm_version' => 'scorm12'], required: false);
        $enrollment = $store->enrollments->enroll($course->id, LearnerId::of($learner));
        $store->learning->launch($enrollment, $unit->id);
        $store->lrs->saveState('https://example.org/au/'.$learner, $enrollment->registration, 'bookmark', '{"page":3}');

        $launch = $store->scorm->launch($sco, $enrollment);
        $store->scorm->commit($launch->token, ['cmi.core.lesson_location' => '2'], false);
        $store->connection->delete(CourseTables::PROGRESS, ['enrollment_id' => $enrollment->id->value]);
        $store->enrollments->record($enrollment, $page, Outcome::passed(Score::scaled(0.5)));
        $store->enrollments->record($enrollment, $page, Outcome::completed());
        $store->retryStore->save(new RetryRequest(RetryRequestId::generate(), $enrollment->id, $page->id, 'Ill', $store->clock->now()));
        $store->enrollmentStore->claimSatisfaction($enrollment->id, $course->id->value, 's-'.$learner, $store->clock->now());
        $store->enrollmentStore->claimImport($enrollment->id, 'result', $store->clock->now());

        return $store->enrollments->get($enrollment->id);
    }

    /**
     * @return array<string, int> how many rows each table holds under the enrollment
     */
    private function rowsOf(Store $store, Enrollment $enrollment): array
    {
        $rows = [];

        foreach ([CourseTables::PROGRESS, CourseTables::RETRY, CourseTables::SATISFACTION, CourseTables::IMPORTED_RESULT, CourseTables::SESSION, CourseTables::SCORM_ATTEMPT] as $table) {
            $rows[$table] = Store::count($store->connection, 'SELECT COUNT(*) FROM '.$table.' WHERE enrollment_id = ?', [$enrollment->id->value]);
        }

        foreach ([CourseTables::STATEMENT, CourseTables::STATE, CourseTables::ENROLLMENT] as $table) {
            $rows[$table] = Store::count($store->connection, 'SELECT COUNT(*) FROM '.$table.' WHERE registration = ?', [$enrollment->registration]);
        }

        // An attempt gone, its data would name nobody and stay for ever.
        $rows[CourseTables::SCORM_DATA] = 0 === $rows[CourseTables::SCORM_ATTEMPT]
            ? Store::count($store->connection, 'SELECT COUNT(*) FROM '.CourseTables::SCORM_DATA.' WHERE attempt_id NOT IN (SELECT id FROM '.CourseTables::SCORM_ATTEMPT.')')
            : 1;

        return $rows;
    }
}
