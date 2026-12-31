<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Deposit;

use Override;
use Phil\EquipmentRental\Contract\DepositHolder;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Rental;
use Phil\Money\Money;

/**
 * Deposits taken without a payment provider — cash, a cheque —, written down at the counter by
 * `RentalDeposits::record()`. Someone gives the money back by hand: charging and releasing do nothing here.
 */
final readonly class ManualDeposits implements DepositHolder
{
    /**
     * @throws InvalidRental always: there is no provider to hold an amount with
     */
    #[Override]
    public function hold(Rental $rental, Money $amount): string
    {
        throw InvalidRental::because('No payment provider holds the deposits: write down the one received.');
    }

    #[Override]
    public function charge(Rental $rental, string $reference, Money $amount): void
    {
    }

    #[Override]
    public function release(Rental $rental, string $reference): void
    {
    }
}
