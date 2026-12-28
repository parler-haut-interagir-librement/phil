<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Functional\Sms;

use Symfony\Component\Notifier\Event\SentMessageEvent;

/**
 * Every text the transport was given.
 */
final class SentTexts
{
    /** @var list<array{?string, string}> */
    private array $sent = [];

    public function __invoke(SentMessageEvent $event): void
    {
        $message = $event->getMessage()->getOriginalMessage();
        $this->sent[] = [$message->getRecipientId(), $message->getSubject()];
    }

    /**
     * @return list<array{?string, string}> the number and the text of each
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
