<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * An entity that is not audited.
 */
#[ORM\Entity]
class Note
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $text,
    ) {
    }
}
