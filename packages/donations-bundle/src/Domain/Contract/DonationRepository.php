<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Finds and stores the gifts received. A gift stored is changed through `change()`, which two workers never do at once.
 */
interface DonationRepository
{
    public function find(string $id): ?Donation;

    /**
     * Stores a new gift, or a gift found here and changed since.
     */
    public function add(Donation $donation): void;

    /**
     * Reads the gift alone, hands it to `$change` and stores it, in one transaction: a second change of the same gift
     * waits for the first, and an exception of `$change` leaves the gift as it was.
     *
     * @param callable(Donation): void $change
     *
     * @return Donation|null the gift changed, null when there is none
     */
    public function change(string $id, callable $change): ?Donation;

    /**
     * Changes several gifts as `change()` changes one, all in one transaction.
     *
     * @param list<string>                   $ids
     * @param callable(list<Donation>): void $change receives the gifts found, in the order of their identifiers
     *
     * @return list<Donation> the gifts changed
     */
    public function changeAll(array $ids, callable $change): array;

    /**
     * @return list<Donation> the gifts received from `$from` until `$before`, not refunded in full, that no official tax
     *                        receipt covers, the oldest first
     */
    public function withoutTaxReceipt(DateTimeImmutable $from, DateTimeImmutable $before): array;

    /**
     * The gift an official tax receipt was issued for, by the receipt's serial number: the oldest when it covers several.
     */
    public function ofTaxReceipt(string $serialNumber): ?Donation;

    /**
     * @return list<Donation> the donor's gifts, the oldest first
     */
    public function ofCustomer(string $customer): array;

    /**
     * @return list<Donation> the gifts that still hold this address to tell of them, whatever its case, the oldest first
     */
    public function ofTributeAddress(string $address): array;

    /**
     * Drops the addresses to tell of the gifts received before `$before`.
     *
     * @return int how many were dropped
     */
    public function forgetTributeAddresses(DateTimeImmutable $before): int;

    /**
     * @return list<Donation> the gifts of the order, in the order of its lines
     */
    public function ofOrder(string $orderNumber): array;

    /**
     * What the fund received, net of refunds, in its currency: every gift, or those received from `$since` on, or
     * those of one frequency.
     */
    public function collected(string $fund, Currency $currency, ?DateTimeImmutable $since = null, ?Frequency $frequency = null): Money;
}
