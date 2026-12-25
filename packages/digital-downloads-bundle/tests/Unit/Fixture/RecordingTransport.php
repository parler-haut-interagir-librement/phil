<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Fixture;

use Override;
use Stringable;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * A mail transport that keeps what it is given, or refuses it.
 */
final class RecordingTransport implements TransportInterface, Stringable
{
    /** @var list<Email> */
    public array $sent = [];

    public bool $refuses = false;

    /** What the server answers when it refuses, which often repeats the address. */
    public string $refusal = 'The server refused the message.';

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($this->refuses) {
            throw new TransportException($this->refusal, 550);
        }

        if ($message instanceof Email) {
            $this->sent[] = $message;
        }

        return null;
    }

    #[Override]
    public function __toString(): string
    {
        return 'recording://';
    }

    /** @phpstan-impure */
    public function count(): int
    {
        return \count($this->sent);
    }
}
