<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * Its table is a word SQL reserves, quoted in the statements of the plan.
 */
#[ORM\Entity]
#[ORM\Table(name: '`order`')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind')]
#[ORM\DiscriminatorMap(['online' => OnlineSale::class])]
#[TenantScoped(field: 'tenantRef')]
abstract class Sale
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column]
    public string $tenantRef = '';

    #[ORM\ManyToOne]
    public ?Region $region = null;
}
