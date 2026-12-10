<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Fixture;

use LogicException;
use Override;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;

final class RecordingSender implements ReminderSender
{
    /** @var list<Reminder> */
    public array $sent = [];

    /** @var list<string> the order numbers whose reminder fails */
    public array $failing = [];

    /** Whether the sender fails as a bug would, with an exception that is not a refusal. */
    public bool $crash = false;

    #[Override]
    public function send(Reminder $reminder): void
    {
        if ($this->crash) {
            throw new LogicException('The sender is broken.');
        }

        if (\in_array($reminder->orderNumber, $this->failing, true)) {
            throw ReminderNotSent::because('The mail server refused it.');
        }

        $this->sent[] = $reminder;
    }
}
