<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\CoursesBundle\Domain\Contract\AssignmentRepository;
use Phil\CoursesBundle\Domain\Model\Assignment;
use Phil\CoursesBundle\Domain\Model\Obligation;
use Phil\CoursesBundle\Domain\Training\AssigneeKind;
use Phil\CoursesBundle\Domain\ValueObject\AssignmentId;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;

/**
 * The assignments of another store, where a competing run goes through once, right after the first page of
 * obligations is read: the run reading that page acts on what the other already did.
 */
final class RacingAssignments implements AssignmentRepository
{
    /**
     * @param ?Closure(): mixed $competitor
     */
    public function __construct(
        private readonly AssignmentRepository $inner,
        private ?Closure $competitor,
    ) {
    }

    #[Override]
    public function save(Assignment $assignment): void
    {
        $this->inner->save($assignment);
    }

    #[Override]
    public function find(AssignmentId $id): ?Assignment
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function remove(AssignmentId $id): void
    {
        $this->inner->remove($id);
    }

    #[Override]
    public function ofGroups(int $limit, int $offset = 0): array
    {
        return $this->inner->ofGroups($limit, $offset);
    }

    #[Override]
    public function ofCourse(CourseId $course): array
    {
        return $this->inner->ofCourse($course);
    }

    #[Override]
    public function to(AssigneeKind $kind, string $assignee): array
    {
        return $this->inner->to($kind, $assignee);
    }

    #[Override]
    public function saveObligation(Obligation $obligation): void
    {
        $this->inner->saveObligation($obligation);
    }

    #[Override]
    public function replaceObligation(Obligation $obligation, int $cycle, array $reminders): bool
    {
        return $this->inner->replaceObligation($obligation, $cycle, $reminders);
    }

    #[Override]
    public function claimNotices(Obligation $obligation): bool
    {
        return $this->inner->claimNotices($obligation);
    }

    #[Override]
    public function returnNotices(Obligation $obligation, array $notices): void
    {
        $this->inner->returnNotices($obligation, $notices);
    }

    #[Override]
    public function obligation(AssignmentId $assignment, LearnerId $learner): ?Obligation
    {
        return $this->inner->obligation($assignment, $learner);
    }

    #[Override]
    public function obligationsOf(LearnerId $learner): array
    {
        return $this->inner->obligationsOf($learner);
    }

    #[Override]
    public function obligationsFor(CourseId $course, LearnerId $learner): array
    {
        return $this->inner->obligationsFor($course, $learner);
    }

    #[Override]
    public function actionable(DateTimeImmutable $horizon, DateTimeImmutable $now, int $limit, ?array $after = null): array
    {
        $page = $this->inner->actionable($horizon, $now, $limit, $after);
        $competitor = $this->competitor;
        $this->competitor = null;

        if ($competitor instanceof Closure) {
            $competitor();
        }

        return $page;
    }

    #[Override]
    public function dueBy(DateTimeImmutable $horizon, int $limit, int $offset = 0): array
    {
        return $this->inner->dueBy($horizon, $limit, $offset);
    }

    #[Override]
    public function removeOf(LearnerId $learner): void
    {
        $this->inner->removeOf($learner);
    }
}
