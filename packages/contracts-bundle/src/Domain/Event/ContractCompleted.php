<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

/**
 * The last signer signed: the contract is in force, and its certificate of completion can be read.
 */
final readonly class ContractCompleted extends ContractEvent
{
}
