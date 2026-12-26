<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;

/**
 * Pledges in memory that remember the status of each one stored, in the order stored.
 */
final class RecordingPledges implements PledgeRepository
{
    /** @var list<string> */
    public array $stored = [];

    private readonly InMemoryPledges $pledges;

    public function __construct()
    {
        $this->pledges = new InMemoryPledges();
    }

    #[Override]
    public function find(string $id): ?Pledge
    {
        return $this->pledges->find($id);
    }

    #[Override]
    public function add(Pledge $pledge): void
    {
        $this->stored[] = $pledge->status()->value;
        $this->pledges->add($pledge);
    }

    #[Override]
    public function active(string $fund): array
    {
        return $this->pledges->active($fund);
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        return $this->pledges->due($now, $limit);
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        return $this->pledges->ofCustomer($customer);
    }
}
