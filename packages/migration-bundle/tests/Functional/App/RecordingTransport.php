<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional\App;

use Override;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Transport\Dsn;
use Symfony\Component\Notifier\Transport\TransportFactoryInterface;
use Symfony\Component\Notifier\Transport\TransportInterface;

/**
 * The chat transport of the DSN `recording://`: keeps each message as its transport and text.
 */
final class RecordingTransport implements TransportFactoryInterface, TransportInterface
{
    /** @var list<array{?string, string}> */
    public array $sent = [];

    #[Override]
    public function create(Dsn $dsn): TransportInterface
    {
        return $this;
    }

    #[Override]
    public function send(MessageInterface $message): SentMessage
    {
        $this->sent[] = [$message->getTransport(), $message->getSubject()];

        return new SentMessage($message, (string) $this);
    }

    /**
     * Asked by the factory of a DSN, and by the transports of a message.
     */
    #[Override]
    public function supports(Dsn|MessageInterface $supported): bool
    {
        return !$supported instanceof Dsn || 'recording' === $supported->getScheme();
    }

    #[Override]
    public function __toString(): string
    {
        return 'recording';
    }
}
