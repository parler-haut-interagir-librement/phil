<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Port;

use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Domain\Donation\Donation;

/**
 * Who made a gift, as the application knows them: from the account `Donation::$customer` names, or, for a guest, from
 * the order `Donation::$orderNumber`. Asked when a message is written, so that no queue holds a name or an address.
 *
 * An anonymous donor is still given: they are thanked and receive their tax receipt; their name goes nowhere else.
 */
interface DonorDirectory
{
    public function donorOf(Donation $donation): ?Donor;
}
