<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A contract in force was renewed: its end moved to `$endsAt`.
 */
final readonly class ContractRenewed extends ContractEvent
{
    public function __construct(
        string $contractId,
        string $template,
        string $party,
        public DateTimeImmutable $endsAt,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($contractId, $template, $party, $occurredAt);
    }
}
