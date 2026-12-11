<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\AuditBundle\Application\Attribute\AuditPersonal;

/**
 * A mapped superclass whose private property is personal: the mark is read up the hierarchy.
 */
#[ORM\MappedSuperclass]
abstract class Person
{
    #[ORM\Column(nullable: true)]
    #[AuditPersonal]
    private ?string $phone = null;

    public function call(?string $phone): void
    {
        $this->phone = $phone;
    }
}
