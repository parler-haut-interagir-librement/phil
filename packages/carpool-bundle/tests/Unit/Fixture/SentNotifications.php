<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Override;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A bus that keeps the notifications sent.
 */
final class SentNotifications implements MessageBusInterface
{
    /** @var list<SendNotification> */
    public array $sent = [];

    #[Override]
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->sent[] = $message instanceof SendNotification ? $message : throw new RuntimeException('Not a notification.');

        return new Envelope($message);
    }
}
