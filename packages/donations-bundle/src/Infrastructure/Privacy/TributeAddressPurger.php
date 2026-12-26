<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Privacy;

use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\PrivacyBundle\Application\Contract\RetentionPurger;
use Phil\PrivacyBundle\Domain\Retention\PurgeOrder;

/**
 * Drops the addresses to tell of a gift that no notice took: a mail refused for good, or notices the application turned
 * off. The retention schedule names the store and the period.
 */
final readonly class TributeAddressPurger implements RetentionPurger
{
    public const string STORE = DonationTables::DONATION.'.tribute_notify';

    public function __construct(
        private DonationRepository $donations,
    ) {
    }

    #[Override]
    public function store(): string
    {
        return self::STORE;
    }

    #[Override]
    public function purge(PurgeOrder $order): int
    {
        return $this->donations->forgetTributeAddresses($order->cutoff);
    }
}
