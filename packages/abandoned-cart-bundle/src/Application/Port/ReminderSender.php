<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Application\Port;

use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;

/**
 * Writes and sends a reminder: by email through Symfony Mailer, as the application's notifications do, or otherwise.
 * The message names the sender, gives its mailing address and a way to reach it, and carries the unsubscribe link
 * (CASL, s. 6(2) and 11); it offers no discount.
 */
interface ReminderSender
{
    /**
     * @throws ReminderNotSent when the reminder could not be sent
     */
    public function send(Reminder $reminder): void;
}
