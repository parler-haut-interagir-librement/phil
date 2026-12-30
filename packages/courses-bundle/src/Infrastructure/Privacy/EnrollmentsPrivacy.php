<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\CoursesBundle\Domain\Contract\EnrollmentRepository;
use Phil\CoursesBundle\Domain\Contract\RetryRequestRepository;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\Progress;
use Phil\CoursesBundle\Domain\Model\RetryRequest;
use Phil\CoursesBundle\Domain\ValueObject\EnrollmentId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The enrollments of a learner in an access or erasure request, under the module `courses_enrollments`: the person is
 * named by the stable identifier the courses know them by. The export gives their enrollments, their progress and their
 * requests for a second chance, without who decided them. The erasure deletes the enrollments with everything kept under
 * them, the SCORM and cmi5 records too: those modules find their records by the enrollments, and may run after this one
 * or have failed. The requests of others the person decided are kept without their name.
 */
final readonly class EnrollmentsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'courses_enrollments';

    public function __construct(
        private EnrollmentRepository $enrollments,
        private RetryRequestRepository $requests,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $learner = $this->learner($subject);
        $enrollments = $learner instanceof LearnerId ? $this->enrollments->ofLearner($learner) : [];
        $progresses = [];

        foreach ($enrollments as $enrollment) {
            array_push($progresses, ...array_values(array_map($this->progress(...), $this->enrollments->progresses($enrollment->id))));
        }

        return array_filter([
            'enrollments' => array_map(static fn (Enrollment $enrollment): array => [
                'enrollment' => $enrollment->id->value,
                'course' => $enrollment->course->value,
                'cycle' => $enrollment->cycle,
                'enrolled_at' => $enrollment->enrolledAt->format(DateTimeInterface::ATOM),
                'completed_at' => $enrollment->completedAt?->format(DateTimeInterface::ATOM),
            ], $enrollments),
            'progress' => $progresses,
            'second_chances' => array_map(static fn (RetryRequest $request): array => [
                'enrollment' => $request->enrollment->value,
                'activity' => $request->activity->value,
                'reason' => $request->reason,
                'requested_at' => $request->requestedAt->format(DateTimeInterface::ATOM),
                'decision' => $request->decision->value,
                'decided_at' => $request->decidedAt?->format(DateTimeInterface::ATOM),
                'note' => $request->note,
            ], $this->requests->ofEnrollments(...array_map(static fn (Enrollment $enrollment): EnrollmentId => $enrollment->id, $enrollments))),
        ], static fn (array $records): bool => [] !== $records);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $learner = $this->learner($subject);

        if ($learner instanceof LearnerId) {
            $this->enrollments->removeOf($learner);
            $this->requests->forgetDecider($learner->value);
        }

        return ErasureReport::of(self::MODULE, [
            CourseTables::ENROLLMENT => ErasureEffect::Deleted,
            CourseTables::PROGRESS => ErasureEffect::Deleted,
            CourseTables::SATISFACTION => ErasureEffect::Deleted,
            CourseTables::IMPORTED_RESULT => ErasureEffect::Deleted,
            CourseTables::RETRY => ErasureEffect::Redacted,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function progress(Progress $progress): array
    {
        return [
            'enrollment' => $progress->enrollment->value,
            'activity' => $progress->activity->value,
            'completed' => $progress->completed,
            'success' => $progress->success,
            'waived' => $progress->waived,
            'score' => $progress->score?->scaled,
            'failures' => $progress->failures,
            'extra_tries' => $progress->extraTries,
            'started_at' => $progress->startedAt?->format(DateTimeInterface::ATOM),
            'satisfied_at' => $progress->satisfiedAt?->format(DateTimeInterface::ATOM),
            'updated_at' => $progress->updatedAt->format(DateTimeInterface::ATOM),
        ];
    }

    private function learner(DataSubject $subject): ?LearnerId
    {
        try {
            return LearnerId::of($subject->value);
        } catch (CoursesException) {
            return null;
        }
    }
}
