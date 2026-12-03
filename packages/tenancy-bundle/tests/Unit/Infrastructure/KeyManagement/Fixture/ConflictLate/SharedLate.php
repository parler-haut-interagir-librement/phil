<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\ConflictLate;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An entity every tenant shares whose first encrypted column is harmless and whose second names the key of a column
 * of a tenant-scoped entity.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shared_late')]
class SharedLate
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'late.first')]
    public string $first = '';

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'note.title')]
    public string $second = '';
}
