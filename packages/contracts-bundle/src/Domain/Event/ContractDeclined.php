<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A signer declined: the contract is closed, its other links open nothing more.
 */
final readonly class ContractDeclined extends ContractEvent
{
    public function __construct(
        string $contractId,
        string $template,
        string $party,
        public int $signerPosition,
        public string $role,
        public ?string $reason,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($contractId, $template, $party, $occurredAt);
    }
}
