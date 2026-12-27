<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Override;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Keeps the mails it is given, or fails as a server that does not answer.
 */
final class Mailbox implements MailerInterface
{
    /** @var list<Email> */
    public array $sent = [];

    public bool $down = false;

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->down) {
            throw new RuntimeException('The mail server does not answer.');
        }

        \assert($message instanceof Email);
        $this->sent[] = $message;
    }
}
