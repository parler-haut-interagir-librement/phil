<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Functional\App;

use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * The emails the null transport was handed, read without the debug listener of FrameworkBundle.
 */
final class SentEmails
{
    /** @var list<Email> */
    private array $emails = [];

    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();
        if ($message instanceof Email && !$event->isQueued()) {
            $this->emails[] = $message;
        }
    }

    public function count(): int
    {
        return \count($this->emails);
    }

    public function text(int $index): string
    {
        return (string) ($this->emails[$index] ?? null)?->getTextBody();
    }
}
