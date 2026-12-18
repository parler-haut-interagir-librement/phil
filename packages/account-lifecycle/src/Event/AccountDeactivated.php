<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A warned account was deactivated before its erasure. Identifiers only.
 */
final readonly class AccountDeactivated implements DomainEvent
{
    public function __construct(
        public string $accountId,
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
