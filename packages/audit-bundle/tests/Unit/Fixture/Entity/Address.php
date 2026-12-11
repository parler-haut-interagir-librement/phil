<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class Address
{
    public function __construct(
        #[ORM\Column]
        public string $city = '',
    ) {
    }
}
