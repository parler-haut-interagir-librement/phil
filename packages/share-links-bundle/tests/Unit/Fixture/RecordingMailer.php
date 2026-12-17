<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class RecordingMailer implements MailerInterface
{
    /** @var list<Email> */
    public array $sent = [];

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        \assert($message instanceof Email);
        $this->sent[] = $message;
    }

    public function forget(): void
    {
        $this->sent = [];
    }

    /**
     * The token of the subscription the last email links to.
     */
    public function lastToken(): string
    {
        $text = implode("\n", array_map(static fn (Email $email): string => (string) $email->getTextBody(), \array_slice($this->sent, -1)));
        \assert(1 === preg_match('#/s/subscription/([A-Za-z0-9_-]{43})#', $text, $match));

        return $match[1];
    }
}
