<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class RecordingMailer implements MailerInterface
{
    /** @var list<Email> */
    public array $sent = [];

    public bool $isDown = false;

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->isDown) {
            throw new TransportException('The server is down.');
        }

        if ($message instanceof Email) {
            $this->sent[] = $message;
        }
    }
}
