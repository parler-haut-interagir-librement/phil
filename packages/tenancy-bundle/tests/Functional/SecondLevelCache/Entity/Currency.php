<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\SecondLevelCache\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Reference data every tenant shares, in the second-level cache, with a cached collection of tenant-scoped entities.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cached_currency')]
#[ORM\Cache]
class Currency
{
    /** @var Collection<int, Invoice> */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'currency')]
    #[ORM\Cache]
    public Collection $invoices;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 3)]
        public string $id,
    ) {
        $this->invoices = new ArrayCollection();
    }
}
