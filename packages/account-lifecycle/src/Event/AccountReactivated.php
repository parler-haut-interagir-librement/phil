<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A warned account left the lifecycle before its erasure: activity, the keep-alive link, an exemption or a relation
 * taken up again. `wasDeactivated` says whether it was reactivated. Identifiers only.
 */
final readonly class AccountReactivated implements DomainEvent
{
    public function __construct(
        public string $accountId,
        public bool $wasDeactivated,
        public bool $keptAlive,
        public DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
