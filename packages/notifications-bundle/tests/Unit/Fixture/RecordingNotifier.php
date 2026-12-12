<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use RuntimeException;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

final class RecordingNotifier implements NotifierInterface
{
    /** @var list<array{Notification, list<RecipientInterface>}> */
    public array $sent = [];

    /** How many of the next notifications fail, as a transport that is down. */
    public int $failures = 0;

    /** @var (Closure(): void)|null what happens while a notification is sent, such as time passing */
    public ?Closure $during = null;

    #[Override]
    public function send(Notification $notification, RecipientInterface ...$recipients): void
    {
        if ($this->failures > 0) {
            --$this->failures;

            throw new RuntimeException('The chat is down.');
        }

        if ($this->during instanceof Closure) {
            ($this->during)();
        }

        $this->sent[] = [$notification, array_values($recipients)];
    }
}
