<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application;

use Override;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Notification\ChatNotificationInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * A notification written out, as Symfony Notifier sends it; {@see ChatMessages} writes it for a chat channel.
 */
final class OutgoingNotification extends Notification implements ChatNotificationInterface
{
    /**
     * @param list<string> $channels
     */
    public function __construct(
        string $subject,
        array $channels,
        private readonly ChatMessages $chats = new ChatMessages(),
    ) {
        parent::__construct($subject, $channels);
    }

    #[Override]
    public function asChatMessage(RecipientInterface $recipient, ?string $transport = null): ChatMessage
    {
        return $this->chats->of($this, $transport);
    }
}
