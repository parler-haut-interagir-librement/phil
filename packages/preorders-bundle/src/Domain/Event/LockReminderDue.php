<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release locks soon: the application reminds this buyer, by the order number, that the pre-order may still be
 * changed or withdrawn until then, with a link to stop the reminders ({@see \Phil\PreordersBundle\Application\Preorders::stopReminders()}).
 */
final readonly class LockReminderDue extends PreorderEvent
{
}
