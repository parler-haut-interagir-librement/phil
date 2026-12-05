<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Domain\Notification;

/**
 * A notification Apple signed, read: its identifier — the `jti` of its token, or the SHA-256 of the token when it
 * carries none —, its type — null for a type this package does not know, acknowledged and left alone —, the subject it
 * is about, and when the event happened, in seconds.
 */
final readonly class AppleNotification
{
    public function __construct(
        public string $id,
        public ?NotificationType $type,
        public string $subject,
        public ?int $eventTime = null,
    ) {
    }
}
