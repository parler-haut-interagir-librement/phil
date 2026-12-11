<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;

/**
 * A warned account was deactivated before its erasure. Identifiers only.
 */
final readonly class AccountDeactivated
{
    public function __construct(
        public string $accountId,
        public DateTimeImmutable $eraseAt,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
