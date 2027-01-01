<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Money\Money;

/**
 * What a rental costs after its return, and what its deposit pays of it: the late fee, plus the damages someone set.
 */
final readonly class Settlement
{
    /** What is taken from the deposit. */
    public Money $charged;

    /** What the deposit does not cover, still to be paid. */
    public Money $due;

    /** What is left of the deposit. */
    public Money $released;

    /**
     * @param Money $deposit   what was held, zero without a deposit
     * @param bool  $collected whether the deposit was charged and the rest released
     *
     * @throws InvalidRental when an amount is negative or the currencies differ
     */
    public function __construct(
        public Money $deposit,
        public Money $lateFee,
        public Money $damages,
        public bool $collected = false,
    ) {
        foreach ([$deposit, $lateFee, $damages] as $amount) {
            if ($amount->isNegative() || !$amount->currency->equals($deposit->currency)) {
                throw InvalidRental::because('The amounts of a settlement are not negative and are in one currency.');
            }
        }

        $total = $lateFee->add($damages);
        $this->charged = $total->isGreaterThan($deposit) ? $deposit : $total;
        $this->due = $total->subtract($this->charged);
        $this->released = $deposit->subtract($this->charged);
    }

    public function collected(): self
    {
        return new self($this->deposit, $this->lateFee, $this->damages, true);
    }
}
