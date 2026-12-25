<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;

/**
 * Inherits the reference to the sale, whose column is in the table of its parent, and has one of its own.
 */
#[ORM\Entity]
#[ORM\Table(name: 'signed_receipt')]
class SignedReceipt extends Receipt
{
    #[ORM\ManyToOne]
    public ?OnlineSale $signedSale = null;
}
