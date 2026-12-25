<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\NotificationsBundle\Application\Contract\RemoteNotificationReceiver;
use Phil\NotificationsBundle\Application\Exception\UnknownNotificationType;
use Phil\NotificationsBundle\Application\RemoteNotification;
use Throwable;

/**
 * Keeps what it receives, and refuses the type `unknown` as an undeclared one.
 */
final class RecordingReceiver implements RemoteNotificationReceiver
{
    /** @var list<RemoteNotification> */
    public array $received = [];

    /** Thrown by the next notification, then forgotten. */
    public ?Throwable $failure = null;

    #[Override]
    public function receive(RemoteNotification $notification): void
    {
        if ($this->failure instanceof Throwable) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        if ('unknown' === $notification->type) {
            throw UnknownNotificationType::named('unknown');
        }

        $this->received[] = $notification;
    }
}
