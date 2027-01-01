<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Exception;

use DomainException;
use Phil\EquipmentRental\RentalDecision;

/**
 * A rental that cannot be booked, moved or handed over: the decision gives every reason.
 */
final class RentalRefused extends DomainException implements RentalException
{
    public function __construct(
        public readonly RentalDecision $decision,
    ) {
        parent::__construct('The rental is refused: its decision gives the reasons.');
    }
}
