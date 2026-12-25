<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;

/**
 * Not tenant-scoped, but each row belongs to a sale of a tenant.
 */
#[ORM\Entity]
#[ORM\Table(name: 'Receipt')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind')]
#[ORM\DiscriminatorMap(['signed' => SignedReceipt::class])]
abstract class Receipt
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\ManyToOne]
    public ?Sale $sale = null;
}
