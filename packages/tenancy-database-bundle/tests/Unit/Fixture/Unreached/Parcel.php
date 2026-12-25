<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;

/**
 * References a subclass of the sale, whose table is reached through its parent's.
 */
#[ORM\Entity]
#[ORM\Table(name: 'parcel')]
class Parcel extends Shipment
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\OneToOne]
    public ?OnlineSale $sale = null;
}
