<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A reminder went out to a warned account; `reminder` is its index in the policy. Identifiers only.
 */
final readonly class ReminderSent implements DomainEvent
{
    public function __construct(
        public string $accountId,
        public int $reminder,
        public DateTimeImmutable $eraseAt,
        public DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
