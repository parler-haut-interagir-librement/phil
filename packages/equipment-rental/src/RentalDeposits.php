<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\EquipmentRental\Contract\DepositHolder;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Event\RentalSettled;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\Money\Currency;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The deposit of a rental, held without being charged, then what it pays at the return: the late fee, and the damages
 * someone set. The provider is called outside the lock of the equipments, except to release the deposit of a rental that
 * could leave meanwhile. A call that failed is made again by the same method.
 */
final readonly class RentalDeposits
{
    private RentalLock $lock;

    public function __construct(
        Rentals $rentals,
        private DepositHolder $holder,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
        $this->lock = new RentalLock($rentals);
    }

    /**
     * Holds the deposit its equipments ask for. A rental without one, or whose deposit is held already, is given back
     * as it is. When the rental is cancelled or given another deposit during the call, this one is released.
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it left already, is closed, or was given another deposit during the call
     */
    public function hold(string $id): Rental
    {
        $rental = $this->lock->rental($id);
        $deposit = $rental->deposit();

        if (!$deposit instanceof Money || null !== $rental->depositReference) {
            return $rental;
        }

        // Refused before the provider is called when the rental does not take a deposit any more.
        $rental->withDeposit('pending');
        $reference = $this->holder->hold($rental, $deposit);

        try {
            return $this->lock->change($id, static function (Rental $current) use ($reference, $deposit): Rental {
                if (true !== $current->deposit()?->equals($deposit)) {
                    throw InvalidRental::because('The deposit of the rental changed in the meantime: try again.');
                }

                if (null !== $current->depositReference && $reference !== $current->depositReference) {
                    throw InvalidRental::because('The rental was given another deposit in the meantime.');
                }

                return $reference === $current->depositReference ? $current : $current->withDeposit($reference);
            });
        } catch (InvalidRental $invalidRental) {
            $this->holder->release($rental, $reference);

            throw $invalidRental;
        }
    }

    /**
     * Writes down a deposit taken without the provider: cash in an envelope, a cheque.
     *
     * @param string $reference what finds it again; the holder is given it to charge or release the deposit
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it left already, is closed, asks for no deposit or has one already
     */
    public function record(string $id, string $reference): Rental
    {
        return $this->lock->change($id, static function (Rental $rental) use ($reference): Rental {
            if (!$rental->deposit() instanceof Money || null !== $rental->depositReference) {
                throw InvalidRental::because('The rental asks for no deposit, or has one already.');
            }

            return $rental->withDeposit($reference);
        });
    }

    /**
     * Releases the whole deposit of a rental that did not leave: cancelled, expired, or about to change its equipments.
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it left: `settle()` releases what is not charged
     */
    public function release(string $id): Rental
    {
        return $this->lock->change($id, function (Rental $rental): Rental {
            if (null === $rental->depositReference) {
                return $rental;
            }

            if ($rental->handedOverAt instanceof DateTimeImmutable) {
                throw InvalidRental::because('The deposit of a rental that left is released when it is settled.');
            }

            $this->holder->release($rental, $rental->depositReference);

            return $rental->withoutDeposit();
        });
    }

    /**
     * Settles a returned rental: its late fee and the damages are charged to its deposit, the rest of the deposit is
     * released, and its settlement says what is still due. Settling again after the provider failed charges the amounts
     * of the first time.
     *
     * @param ?Money $damages what someone decided, after looking at the pieces; none by default
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it is not returned, or the damages are negative or in another currency
     */
    public function settle(string $id, ?Money $damages = null): Rental
    {
        $rental = $this->lock->change($id, function (Rental $rental) use ($damages): Rental {
            if ($rental->settlement instanceof Settlement) {
                return $rental;
            }

            $deposit = $rental->deposit();
            $late = $rental->lateFee($this->clock->now());
            $currency = $deposit->currency ?? $late->currency ?? $damages?->currency;

            if (!$currency instanceof Currency) {
                throw InvalidRental::because('A rental without a deposit, a late fee or damages has nothing to settle.');
            }

            $zero = Money::zero($currency);

            return $rental->settle(new Settlement(null === $rental->depositReference ? $zero : $deposit ?? $zero, $late ?? $zero, $damages ?? $zero));
        });
        $settlement = $rental->settlement;

        if (!$settlement instanceof Settlement || $settlement->collected) {
            return $rental;
        }

        if (null !== $rental->depositReference) {
            $settlement->charged->isPositive()
                ? $this->holder->charge($rental, $rental->depositReference, $settlement->charged)
                : $this->holder->release($rental, $rental->depositReference);
        }

        $collected = $settlement->collected();
        $settled = $this->lock->change($id, static fn (Rental $current): Rental => true === $current->settlement?->collected ? $current : $current->settle($collected));

        // Two settlements at once make the same calls to the provider; only the one saved is announced.
        if ($collected === $settled->settlement) {
            $this->events?->dispatch(new RentalSettled($settled->id, $settled->reference));
        }

        return $settled;
    }
}
