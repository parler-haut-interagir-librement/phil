<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;

/**
 * A reminder went out to a warned account; `reminder` is its index in the policy. Identifiers only.
 */
final readonly class ReminderSent
{
    public function __construct(
        public string $accountId,
        public int $reminder,
        public DateTimeImmutable $eraseAt,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
