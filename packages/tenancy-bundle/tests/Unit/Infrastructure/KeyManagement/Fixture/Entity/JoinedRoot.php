<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * The tenant-scoped root of a joined hierarchy, whose encrypted columns live in its own table, one of them in an embedded object.
 */
#[ORM\Entity]
#[ORM\Table(name: 'joined_root')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['child' => JoinedChild::class])]
#[TenantScoped(field: 'tenantRef')]
abstract class JoinedRoot
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(name: 'tenant_ref', length: 255)]
    public string $tenantRef = '';

    #[ORM\Column(length: 255)]
    #[Encrypted]
    public string $code = '';

    #[ORM\Embedded(class: CardAddress::class)]
    public CardAddress $address;

    public function __construct()
    {
        $this->address = new CardAddress();
    }
}
