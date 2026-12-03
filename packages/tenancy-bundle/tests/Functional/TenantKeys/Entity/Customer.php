<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An entity owned by one tenant, with a column encrypted under the scope Symfony derives from it and a column
 * encrypted under a key it names, and a column in the clear.
 */
#[ORM\Entity]
#[ORM\Table(name: 'customer')]
#[TenantScoped(field: 'tenantRef')]
class Customer
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'tenant_ref', length: 255)]
        public string $tenantRef,
        #[ORM\Column(length: 255)]
        #[Encrypted]
        public string $phone,
        #[ORM\Column(length: 255, nullable: true)]
        #[Encrypted(key: 'customer.note')]
        public ?string $note = null,
        #[ORM\Column(length: 255)]
        public string $city = '',
    ) {
    }
}
