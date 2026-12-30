<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application\Training;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\CoursesBundle\Application\Contract\TrainingNotifier;
use Phil\CoursesBundle\Application\Enrollments;
use Phil\CoursesBundle\Domain\Contract\AssignmentRepository;
use Phil\CoursesBundle\Domain\Contract\EnrollmentRepository;
use Phil\CoursesBundle\Domain\Event\ObligationOverdue;
use Phil\CoursesBundle\Domain\Event\ObligationRenewed;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Model\Obligation;
use Phil\CoursesBundle\Domain\Training\ReminderStage;
use Phil\CoursesBundle\Domain\Training\TrainingNotice;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * One run of the mandatory training, from the scheduler or the console: the groups and units reach their new members;
 * each obligation not completed gets the reminder its due date calls for, once a cycle — before the due date, on it,
 * and overdue, the person who assigned the course told too —; and each completion whose renewal came opens a new
 * cycle, due a grace period after the renewal, the learner's enrollment starting again. The obligations are read a
 * batch at a time, so that a run holds a bounded number in memory.
 *
 * A reminder or a renewal is noted by a conditional write before anything is sent: when two runs act on the same
 * obligation — two workers, a run Messenger delivers again —, only the one whose write lands sends the reminder or
 * renews the enrollment. The notices are noted with it: one that cannot be sent is owed until a later run sends it, and
 * the run goes on with the next learner.
 */
final readonly class TrainingRun
{
    private NoticeDelivery $notices;

    public function __construct(
        private AssignmentRepository $assignments,
        private Assignments $training,
        private EnrollmentRepository $enrollmentStore,
        private Enrollments $enrollments,
        private TrainingSettings $settings,
        private ClockInterface $clock,
        ?TrainingNotifier $notifier = null,
        private ?EventDispatcherInterface $events = null,
        private DateTimeZone $zone = new DateTimeZone('UTC'),
    ) {
        $this->notices = new NoticeDelivery($assignments, $notifier);
    }

    public function run(): TrainingReport
    {
        [$reached, $skipped] = $this->synchronize();
        $now = $this->clock->now();
        // 25 hours more: the last day, in the site's time zone, may begin 25 hours before the due moment.
        $horizon = $now->add(new DateInterval(\sprintf('P%dDT25H', $this->settings->reminderDays)));
        $reminded = 0;
        $renewed = 0;
        $failures = [];
        $after = null;

        do {
            $page = $this->assignments->actionable($horizon, $now, $this->settings->batch, $after);

            foreach ($page as $obligation) {
                $owed = [] !== $obligation->notices;

                if ($obligation->isRenewable($now)) {
                    if ($this->renew($obligation)) {
                        ++$renewed;
                        $owed = true;
                    }
                } elseif ($this->remind($obligation, $now)) {
                    ++$reminded;
                    $owed = true;
                }

                if ($owed) {
                    array_push($failures, ...$this->tell($obligation));
                }

                $after = [$obligation->assignment, $obligation->learner];
            }
        } while (\count($page) === $this->settings->batch);

        return new TrainingReport($reached, $reminded, $renewed, $skipped, \count($failures), array_first($failures));
    }

    /**
     * @return array{0: int, 1: int} the members reached and the assignments skipped
     */
    private function synchronize(): array
    {
        $reached = 0;
        $skipped = 0;
        $offset = 0;

        do {
            $page = $this->assignments->ofGroups($this->settings->batch, $offset);

            foreach ($page as $assignment) {
                try {
                    $reached += $this->training->synchronize($assignment);
                } catch (CoursesException) {
                    ++$skipped;
                }
            }

            $offset += $this->settings->batch;
        } while (\count($page) === $this->settings->batch);

        return [$reached, $skipped];
    }

    private function remind(Obligation $obligation, DateTimeImmutable $now): bool
    {
        $stage = $obligation->stage($now, $this->settings->reminderDays, $this->zone);
        [$cycle, $reminders] = [$obligation->cycle, $obligation->reminders];

        if (!$stage instanceof ReminderStage || !$obligation->remind($stage) || !$this->assignments->replaceObligation($obligation, $cycle, $reminders)) {
            return false;
        }

        if (ReminderStage::Overdue === $stage) {
            $this->events?->dispatch(new ObligationOverdue($obligation->assignment->value, $obligation->learner->value, $obligation->course->value));
        }

        return true;
    }

    private function renew(Obligation $obligation): bool
    {
        [$cycle, $reminders, $completedAt] = [$obligation->cycle, $obligation->reminders, $obligation->completedAt];

        if (!$completedAt instanceof DateTimeImmutable || !$obligation->renew($this->settings->graceDays)) {
            return false;
        }

        $this->training->fulfil($obligation, $completedAt);

        if (!$this->assignments->replaceObligation($obligation, $cycle, $reminders)) {
            return false;
        }

        $this->events?->dispatch(new ObligationRenewed($obligation->assignment->value, $obligation->learner->value, $obligation->course->value));

        return true;
    }

    /**
     * Sends what the obligation owes, read again: another run may have sent it, or the learner completed the course. A
     * renewal still to be told starts the enrollment again first, which a run stopped half-way did not do.
     *
     * @return list<Throwable>
     */
    private function tell(Obligation $read): array
    {
        $obligation = $this->assignments->obligation($read->assignment, $read->learner);

        if (!$obligation instanceof Obligation) {
            return [];
        }

        if (\in_array(TrainingNotice::Renewed, $obligation->notices, true)) {
            $enrollment = $this->enrollmentStore->findFor($obligation->course, $obligation->learner);

            if ($enrollment instanceof Enrollment) {
                $this->enrollments->renew($enrollment);
            }
        }

        return $this->notices->send($obligation);
    }
}
