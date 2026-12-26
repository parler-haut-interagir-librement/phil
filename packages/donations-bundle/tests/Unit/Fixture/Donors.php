<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Donation\Donation;

/**
 * One donor for every gift, or none.
 */
final class Donors implements DonorDirectory
{
    public function __construct(
        public ?Donor $donor = new Donor('ada@example.org', 'Ada Lovelace', 'en', ['12 Main Street', 'Montréal QC  H2X 1Y4']),
    ) {
    }

    #[Override]
    public function donorOf(Donation $donation): ?Donor
    {
        return $this->donor;
    }
}
