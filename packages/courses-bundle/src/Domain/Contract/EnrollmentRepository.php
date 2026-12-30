<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\Progress;
use Phil\CoursesBundle\Domain\ValueObject\ActivityId;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\EnrollmentId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;

/**
 * The enrollments and the progress of each in each activity.
 */
interface EnrollmentRepository
{
    /**
     * Keeps a new enrollment.
     */
    public function add(Enrollment $enrollment): void;

    /**
     * Keeps the completion of an enrollment, while it is still in the cycle it was read in; one erased meanwhile stays
     * erased.
     */
    public function save(Enrollment $enrollment): void;

    /**
     * Starts a completed enrollment again: its completion is undone, its cycle goes up by one, and its progress and its
     * satisfactions are forgotten. Says false, and changes nothing, when the enrollment is not completed any more, or
     * not in the cycle it was read in: of two renewals at once, one starts it again.
     */
    public function restart(Enrollment $enrollment): bool;

    /**
     * Removes the learner's enrollments with everything kept under them: progress, satisfactions, imported results,
     * requests for a second chance, SCORM attempts, launch sessions, and the statements and state documents of their
     * registrations in the bundle's own store.
     */
    public function removeOf(LearnerId $learner): void;

    public function find(EnrollmentId $id): ?Enrollment;

    public function findFor(CourseId $course, LearnerId $learner): ?Enrollment;

    /**
     * @return list<Enrollment> the learner's enrollments, the latest first
     */
    public function ofLearner(LearnerId $learner): array;

    public function progress(EnrollmentId $enrollment, ActivityId $activity): ?Progress;

    /**
     * @return array<string, Progress> the progress of the enrollment, by activity identifier
     */
    public function progresses(EnrollmentId $enrollment): array;

    /**
     * Keeps the progress of an enrollment; nothing is kept once the enrollment is erased.
     */
    public function saveProgress(Progress $progress): void;

    /**
     * Notes that a result of a file is imported for the enrollment, once: says whether this call noted it, false when it
     * was imported already.
     *
     * @param string $result a fingerprint of the result, 64 characters at most
     */
    public function claimImport(EnrollmentId $enrollment, string $result, DateTimeImmutable $at): bool;

    /**
     * Forgets a result noted by `claimImport()` that could not be recorded.
     */
    public function releaseImport(EnrollmentId $enrollment, string $result): void;

    /**
     * @return list<string> the blocks, and the course, whose `satisfied` statement the enrollment has, by identifier
     */
    public function satisfactions(EnrollmentId $enrollment): array;

    /**
     * Notes that the `satisfied` statement of a block or of the course is issued for the enrollment, once: says whether
     * this call noted it, false when it was noted already or the enrollment is erased.
     *
     * @param string $subject the identifier of the block, or of the course
     */
    public function claimSatisfaction(EnrollmentId $enrollment, string $subject, string $statement, DateTimeImmutable $at): bool;

    /**
     * Forgets a satisfaction noted by `claimSatisfaction()` whose statement could not be kept.
     */
    public function releaseSatisfaction(EnrollmentId $enrollment, string $subject): void;
}
