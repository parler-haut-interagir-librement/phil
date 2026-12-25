<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\SecondLevelCache\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * An entity of one tenant, mapped to the second-level cache by mistake.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cached_invoice')]
#[ORM\Cache]
#[TenantScoped(field: 'tenantRef')]
class Invoice
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public string $id,
        #[ORM\Column]
        public string $tenantRef,
        #[ORM\ManyToOne(inversedBy: 'invoices')]
        public ?Currency $currency = null,
    ) {
    }
}
