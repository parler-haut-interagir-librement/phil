<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * A tenant-scoped entity with a column encrypted under the scope Symfony derives, one under a key it names, one
 * inherited from a mapped superclass, and one in the clear.
 */
#[ORM\Entity]
#[ORM\Table(name: 'tenant_note')]
#[TenantScoped(field: 'tenantRef')]
class TenantNote extends NoteBase
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(name: 'tenant_ref', length: 255)]
    public string $tenantRef = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Encrypted]
    public string $body = '';

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'note.title')]
    public string $title = '';

    #[ORM\Column(length: 255)]
    public string $label = '';
}
