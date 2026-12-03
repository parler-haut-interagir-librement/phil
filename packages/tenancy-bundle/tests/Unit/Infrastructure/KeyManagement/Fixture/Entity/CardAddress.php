<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * An embeddable with an encrypted column, whose field the owning entity carries under a dotted name.
 */
#[ORM\Embeddable]
final class CardAddress
{
    #[ORM\Column(length: 255)]
    #[Encrypted(key: 'card.street')]
    public string $street = '';
}
