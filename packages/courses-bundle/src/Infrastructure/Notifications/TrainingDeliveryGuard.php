<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Infrastructure\Notifications;

use DateTimeImmutable;
use Override;
use Phil\CoursesBundle\Domain\Contract\AssignmentRepository;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Model\Obligation;
use Phil\CoursesBundle\Domain\Training\TrainingNotice;
use Phil\CoursesBundle\Domain\ValueObject\AssignmentId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\NotificationsBundle\Application\Contract\DeliveryGuard;
use Phil\NotificationsBundle\Application\Message\SendNotification;

/**
 * Drops a notice of the mandatory training that no longer holds when the queue delivers it: the learner was erased —
 * the notice would write their identifier back —, completed the course or opened another cycle, or the person to tell
 * is no longer the one who assigned it.
 */
final readonly class TrainingDeliveryGuard implements DeliveryGuard
{
    public function __construct(
        private AssignmentRepository $assignments,
    ) {
    }

    #[Override]
    public function supports(string $type): bool
    {
        return str_starts_with($type, NotificationsTrainingNotifier::PREFIX);
    }

    #[Override]
    public function holds(SendNotification $message, string $recipient): bool
    {
        $manager = NotificationsTrainingNotifier::PREFIX.TrainingNotice::OverdueManager->value === $message->type;

        try {
            $assignment = AssignmentId::of((string) ($message->data['assignment'] ?? ''));
            $obligation = $this->assignments->obligation($assignment, LearnerId::of($manager ? (string) $message->actor : $recipient));
        } catch (CoursesException) {
            return false;
        }

        return $obligation instanceof Obligation
            && !$obligation->completedAt instanceof DateTimeImmutable
            && (string) $obligation->cycle === (string) ($message->data['cycle'] ?? '')
            && (!$manager || $this->assignments->find($assignment)?->assignedBy?->value === $recipient);
    }
}
