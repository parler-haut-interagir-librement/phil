<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\Reservation\Interval;

/**
 * What can be rented of the quantity asked for: three microphones asked for, two free, and the next span with three.
 */
final readonly class QuantityAnswer
{
    /**
     * @param int       $free the pieces free over the whole span
     * @param ?Interval $next the first span as long with the whole quantity, from the start asked for on; `null` when the
     *                        search found none, and the span asked for when it suits
     */
    public function __construct(
        public int $asked,
        public int $free,
        public ?Interval $next,
    ) {
    }

    public function isEnough(): bool
    {
        return $this->free >= $this->asked;
    }
}
