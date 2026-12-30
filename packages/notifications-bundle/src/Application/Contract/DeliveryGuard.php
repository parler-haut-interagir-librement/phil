<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Contract;

use Phil\NotificationsBundle\Application\Message\SendNotification;

/**
 * Says whether a notification still holds when it is delivered, which may be long after it was sent: a queue, a retry.
 * Asked for each recipient before anything is kept or sent; one that no longer holds ends as
 * `DeliveryStatus::Withdrawn`, without another try. An exception fails the delivery, for Messenger to try again.
 */
interface DeliveryGuard
{
    public function supports(string $type): bool;

    public function holds(SendNotification $message, string $recipient): bool;
}
