<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\NotificationsBundle\Application\Contract\DigestSender;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Application\RenderedNotification;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Throwable;

final class RecordingDigests implements DigestSender
{
    /** @var list<array{RecipientInterface, DigestFrequency, list<RenderedNotification>, ?string, int}> */
    public array $sent = [];

    /** Thrown by the next digest, then forgotten. */
    public ?Throwable $failure = null;

    /** What happens while a digest is sent. */
    public ?Closure $during = null;

    public function count(): int
    {
        return \count($this->sent);
    }

    #[Override]
    public function send(RecipientInterface $contact, DigestFrequency $frequency, array $notifications, ?string $locale, int $left): void
    {
        if ($this->failure instanceof Throwable) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        $this->during?->__invoke();
        $this->sent[] = [$contact, $frequency, $notifications, $locale, $left];
    }
}
