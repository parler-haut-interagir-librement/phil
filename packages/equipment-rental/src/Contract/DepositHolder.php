<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Contract;

use Phil\EquipmentRental\Rental;
use Phil\Money\Money;

/**
 * Holds the deposit of a rental with a payment provider, without charging it. Each method may be called again for the
 * same rental after a failure: give the provider an idempotency key made of the rental's identifier, the method's name
 * and the amount, so that nobody is charged twice.
 */
interface DepositHolder
{
    /**
     * Preauthorizes the amount. A rental whose deposit was released may ask for another one: an authorization that is
     * over is not given back, a new one is made.
     *
     * @return string what the provider calls the authorization, 1 to 255 bytes; never a card number
     */
    public function hold(Rental $rental, Money $amount): string;

    /**
     * Charges an amount above zero, up to the deposit, and releases the rest.
     */
    public function charge(Rental $rental, string $reference, Money $amount): void;

    /**
     * Releases the whole deposit.
     */
    public function release(Rental $rental, string $reference): void;
}
