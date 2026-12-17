<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

/**
 * A contract was sent: its document is fixed, and its first signers are asked to sign.
 */
final readonly class ContractSent extends ContractEvent
{
}
