<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application;

use DateTimeImmutable;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;

/**
 * The monthly pledges a donor manages and a scheduled task charges. Charging is the application's: for each pledge
 * due, it opens an order of the line `DonationLine::renewal()` with the pledge's amount, paid by the donor's stored
 * method; the order paid records the month. A pledge taken over by a `PledgeBilling` is charged by it instead.
 */
final readonly class Pledges
{
    /** The most pledges one call to `due()` gives. */
    public const int MAX_DUE = 500;

    public function __construct(
        private PledgeRepository $pledges,
        private ?PledgeBilling $billing = null,
    ) {
    }

    /**
     * @return list<Pledge> up to `$limit` pledges the application is to charge at `$now`, the longest due first
     */
    public function due(DateTimeImmutable $now, int $limit = self::MAX_DUE): array
    {
        return $this->pledges->due($now, max(1, min($limit, self::MAX_DUE)));
    }

    /**
     * The line that charges the pledge's next month.
     */
    public function renewalLine(Pledge $pledge): DonationLine
    {
        return DonationLine::renewal($pledge);
    }

    /**
     * @return list<Pledge>
     */
    public function ofCustomer(string $customer): array
    {
        return $this->pledges->ofCustomer($customer);
    }

    /**
     * @throws DonationRefused when the pledge is unknown or not active
     */
    public function pause(string $id, DateTimeImmutable $at): Pledge
    {
        $pledge = $this->pledge($id);
        $pledge->pause();

        // Stored first: what ends the billing is then told of a pledge already paused.
        $this->pledges->add($pledge);
        $this->billing?->close($pledge, $at);

        return $pledge;
    }

    /**
     * @throws DonationRefused when the pledge is unknown or not paused
     */
    public function resume(string $id, DateTimeImmutable $at): Pledge
    {
        $pledge = $this->pledge($id);
        $pledge->resume($at);
        $pledge->billThrough($this->billing?->open($pledge));

        $this->pledges->add($pledge);

        return $pledge;
    }

    /**
     * @throws DonationRefused when the pledge is unknown or already cancelled
     */
    public function cancel(string $id, DateTimeImmutable $at): Pledge
    {
        $pledge = $this->pledge($id);
        $pledge->cancel($at);

        $this->pledges->add($pledge);
        $this->billing?->close($pledge, $at);

        return $pledge;
    }

    private function pledge(string $id): Pledge
    {
        return $this->pledges->find($id) ?? throw DonationRefused::because(\sprintf('No pledge is known as "%s".', DonationRefused::excerpt($id)));
    }
}
