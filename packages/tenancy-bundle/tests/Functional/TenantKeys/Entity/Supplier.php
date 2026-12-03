<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An entity every tenant shares, with an encrypted column: its data key is the one of its column.
 */
#[ORM\Entity]
#[ORM\Table(name: 'supplier')]
class Supplier
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255)]
        #[Encrypted]
        public string $contact,
    ) {
    }
}
