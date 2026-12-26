<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryDonations::class)]
final class InMemoryDonationsTest extends DonationRepositoryContract
{
    #[Override]
    protected function repository(): DonationRepository
    {
        return new InMemoryDonations();
    }
}
