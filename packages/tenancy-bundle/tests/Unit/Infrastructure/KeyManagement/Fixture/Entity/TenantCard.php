<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * A tenant-scoped entity whose encrypted column sits in an embedded object.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tenant_card')]
#[TenantScoped(field: 'tenantRef')]
class TenantCard
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(name: 'tenant_ref', length: 255)]
    public string $tenantRef = '';

    #[ORM\Embedded(class: CardAddress::class)]
    public CardAddress $address;

    public function __construct()
    {
        $this->address = new CardAddress();
    }
}
