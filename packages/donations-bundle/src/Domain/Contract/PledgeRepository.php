<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\Pledge;

/**
 * Finds and stores the monthly pledges. A change to a pledge found here is stored by `add()` again.
 */
interface PledgeRepository
{
    public function find(string $id): ?Pledge;

    /**
     * Stores a new pledge, or a pledge found here and changed since.
     */
    public function add(Pledge $pledge): void;

    /**
     * @return list<Pledge> the active pledges of the fund, the oldest first
     */
    public function active(string $fund): array;

    /**
     * @return list<Pledge> up to `$limit` active pledges due at `$now`, the longest due first
     */
    public function due(DateTimeImmutable $now, int $limit): array;

    /**
     * @return list<Pledge> the donor's pledges, whatever their status, the oldest first
     */
    public function ofCustomer(string $customer): array;
}
