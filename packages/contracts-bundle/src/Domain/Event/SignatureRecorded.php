<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A signer signed; the contract is in force once `ContractCompleted` follows.
 */
final readonly class SignatureRecorded extends ContractEvent
{
    public function __construct(
        string $contractId,
        string $template,
        string $party,
        public int $signerPosition,
        public string $role,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($contractId, $template, $party, $occurredAt);
    }
}
