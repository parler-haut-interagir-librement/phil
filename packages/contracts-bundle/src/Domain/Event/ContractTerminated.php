<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A contract was withdrawn before every signature, or terminated while in force.
 */
final readonly class ContractTerminated extends ContractEvent
{
    public function __construct(
        string $contractId,
        string $template,
        string $party,
        public string $reason,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($contractId, $template, $party, $occurredAt);
    }
}
