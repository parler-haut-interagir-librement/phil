<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Fixture;

use Override;
use Stringable;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\TexterInterface;

final class RecordingTexter implements TexterInterface, Stringable
{
    /**
     * @var list<SmsMessage>
     */
    public array $sent = [];

    public function __construct(
        private readonly ?string $messageId = 'SM1',
    ) {
    }

    #[Override]
    public function send(MessageInterface $message): ?SentMessage
    {
        \assert($message instanceof SmsMessage);
        $this->sent[] = $message;

        if (null === $this->messageId) {
            return null;
        }

        $sent = new SentMessage($message, 'recording');
        $sent->setMessageId($this->messageId);

        return $sent;
    }

    #[Override]
    public function supports(MessageInterface $message): bool
    {
        return $message instanceof SmsMessage;
    }

    #[Override]
    public function __toString(): string
    {
        return 'recording';
    }
}
