<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Override;
use Symfony\Component\Notifier\Channel\ChannelInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * A channel that counts its notifications, or supports none, as the email channel does without a recipient.
 */
final class RecordingChannel implements ChannelInterface
{
    public int $notified = 0;

    public function __construct(
        private readonly bool $supports = true,
    ) {
    }

    #[Override]
    public function notify(Notification $notification, RecipientInterface $recipient, ?string $transportName = null): void
    {
        ++$this->notified;
    }

    #[Override]
    public function supports(Notification $notification, RecipientInterface $recipient): bool
    {
        return $this->supports;
    }
}
