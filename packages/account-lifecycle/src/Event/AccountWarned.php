<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * An inactive account was warned, or set on its way silently when no notice could reach it. Identifiers only.
 */
final readonly class AccountWarned implements DomainEvent
{
    public function __construct(
        public string $accountId,
        public DateTimeImmutable $eraseAt,
        public bool $silent,
        public DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
