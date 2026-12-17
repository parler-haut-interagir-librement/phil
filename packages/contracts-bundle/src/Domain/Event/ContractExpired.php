<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

/**
 * The deadline of a contract passed before every signature: its links open nothing more.
 */
final readonly class ContractExpired extends ContractEvent
{
}
