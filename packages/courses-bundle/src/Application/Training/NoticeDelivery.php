<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application\Training;

use Phil\CoursesBundle\Application\Contract\TrainingNotifier;
use Phil\CoursesBundle\Domain\Contract\AssignmentRepository;
use Phil\CoursesBundle\Domain\Model\Obligation;
use Phil\CoursesBundle\Domain\Training\TrainingNotice;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Throwable;

/**
 * Sends the notices an obligation owes: takes them first, so that one of two runs sends them, then owes again those the
 * notifier threw on, for the next run. A process killed between the two loses them, rather than sending them twice.
 *
 * @internal built by Assignments and TrainingRun
 */
final readonly class NoticeDelivery
{
    public function __construct(
        private AssignmentRepository $assignments,
        private ?TrainingNotifier $notifier = null,
    ) {
    }

    /**
     * @return list<Throwable> why each notice that is still owed could not be sent
     */
    public function send(Obligation $obligation): array
    {
        if ([] === $obligation->notices || !$this->assignments->claimNotices($obligation)) {
            return [];
        }

        $owed = [];
        $failures = [];

        foreach ($obligation->notices as $notice) {
            try {
                $this->notify($notice, $obligation);
            } catch (Throwable $throwable) {
                $owed[] = $notice;
                $failures[] = $throwable;
            }
        }

        if ([] !== $owed) {
            $this->assignments->returnNotices($obligation, $owed);
        }

        return $failures;
    }

    private function notify(TrainingNotice $notice, Obligation $obligation): void
    {
        $recipient = TrainingNotice::OverdueManager === $notice ? $this->assignments->find($obligation->assignment)?->assignedBy : $obligation->learner;

        if ($recipient instanceof LearnerId) {
            $this->notifier?->notify($notice, $recipient->value, $obligation);
        }
    }
}
