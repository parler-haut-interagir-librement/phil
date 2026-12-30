<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\NotificationsBundle\Application\Contract\DeliveryGuard;
use Phil\NotificationsBundle\Application\Message\SendNotification;

/**
 * Answers the same for every notification of one type, and keeps what it was asked.
 */
final class RecordingGuard implements DeliveryGuard
{
    /** @var list<string> */
    public private(set) array $asked = [];

    public function __construct(
        private readonly string $type,
        private readonly bool $holds,
    ) {
    }

    #[Override]
    public function supports(string $type): bool
    {
        return $type === $this->type;
    }

    #[Override]
    public function holds(SendNotification $message, string $recipient): bool
    {
        $this->asked[] = $message->type.' for '.$recipient;

        return $this->holds;
    }
}
