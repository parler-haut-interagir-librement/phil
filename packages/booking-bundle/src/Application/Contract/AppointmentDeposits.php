<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

use Phil\BookingBundle\Domain\ValueObject\Deposit;

/**
 * Where the deposits are paid: the application's commerce side. An implementation passes the idempotency keys of the
 * deposit to its payment provider, and calls `GuestBookings::depositPaid()` once the provider confirms the payment, from
 * its webhook rather than from the page the visitor comes back to.
 */
interface AppointmentDeposits
{
    /**
     * Prepares the payment, once however many times it is asked for one deposit.
     *
     * @param string $returnUrl the absolute address of the appointment's page, where the visitor comes back
     *
     * @return string the address of the payment page
     */
    public function pay(Deposit $deposit, string $returnUrl): string;

    /**
     * Gives a paid deposit back whole, once however many times it is asked: `Deposit::refundKey()` tells the attempts apart
     * from another refund. One that throws is asked again by `GuestBookings::depositPaid()`.
     */
    public function refund(Deposit $deposit): void;
}
