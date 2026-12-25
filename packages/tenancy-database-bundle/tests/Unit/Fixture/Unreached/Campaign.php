<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Shared, and owner of a join table whose rows reference those of a tenant.
 */
#[ORM\Entity]
#[ORM\Table(name: 'campaign')]
class Campaign
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    /** @var Collection<int, Sale> */
    #[ORM\ManyToMany(targetEntity: Sale::class)]
    #[ORM\JoinTable(name: 'campaign_sale')]
    public Collection $sales;

    /** @var Collection<int, Region> */
    #[ORM\ManyToMany(targetEntity: Region::class)]
    #[ORM\JoinTable(name: 'campaign_region')]
    #[ORM\InverseJoinColumn(referencedColumnName: 'code')]
    public Collection $regions;

    public function __construct()
    {
        $this->sales = new ArrayCollection();
        $this->regions = new ArrayCollection();
    }
}
