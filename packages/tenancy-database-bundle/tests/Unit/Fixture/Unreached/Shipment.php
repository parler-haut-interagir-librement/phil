<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;

/**
 * References a sale too, but has no table: its columns are in those of the entities that extend it.
 */
#[ORM\MappedSuperclass]
abstract class Shipment
{
    #[ORM\ManyToOne]
    public ?Sale $exchangedFor = null;
}
