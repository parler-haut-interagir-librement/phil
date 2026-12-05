<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

/**
 * What came of a notification: whether it was received before, the sessions closed, and whether the Apple ID was
 * unlinked from its account.
 */
final readonly class NotificationReceipt
{
    public function __construct(
        public bool $duplicate,
        public int $sessionsClosed = 0,
        public bool $unlinked = false,
    ) {
    }
}
