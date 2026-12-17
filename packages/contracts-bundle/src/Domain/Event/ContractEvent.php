<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A fact of a contract, with its identifiers: a mailing, an invoice or an access grant reads what else it needs from
 * its own store. `Contracts` and `FollowUp` dispatch each one by its class, when given an event dispatcher, before the
 * application flushes.
 */
abstract readonly class ContractEvent implements DomainEvent
{
    public function __construct(
        public string $contractId,
        public string $template,
        public string $party,
        private DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
