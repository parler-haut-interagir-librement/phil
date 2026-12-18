<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Event;

use DateTimeImmutable;
use Override;
use Phil\AccountLifecycle\EraseMode;
use Phil\Ddd\Event\DomainEvent;

/**
 * An account was erased at the end of its notice. Identifiers only.
 */
final readonly class AccountErased implements DomainEvent
{
    public function __construct(
        public string $accountId,
        public EraseMode $mode,
        public DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
