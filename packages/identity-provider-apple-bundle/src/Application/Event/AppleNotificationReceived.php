<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Event;

use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;

/**
 * A notification of Apple's acted on, dispatched once the receiver did its part: the type, the account the Apple ID is
 * linked to — null when it is linked to none —, the sessions closed, whether the link was removed, and the
 * notification's stable identifier, the same on every delivery: a delivery that failed halfway is acted on again, so a
 * listener that must act once tells deliveries apart by it. Identifiers only: neither the subject nor the address.
 */
final readonly class AppleNotificationReceived
{
    public function __construct(
        public NotificationType $type,
        public ?string $accountId,
        public int $sessionsClosed,
        public bool $unlinked,
        public string $notificationId,
    ) {
    }
}
