<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Conflict;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An entity every tenant shares that names the key of a column of a tenant-scoped entity.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shared_title')]
class SharedTitle
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'note.title')]
    public string $title = '';
}
