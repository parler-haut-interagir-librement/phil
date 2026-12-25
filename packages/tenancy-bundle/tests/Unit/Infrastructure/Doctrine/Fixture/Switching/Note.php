<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching;

use Doctrine\ORM\Mapping as ORM;

/**
 * An entity without a tenant of its own, behind a purchase or a member.
 */
#[ORM\Entity]
#[ORM\Table(name: 'note')]
class Note
{
    #[ORM\ManyToOne(cascade: ['detach'])]
    public ?self $next = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public string $id,
        #[ORM\ManyToOne(inversedBy: 'notes')]
        public ?Purchase $purchase = null,
        #[ORM\ManyToOne(inversedBy: 'notes')]
        public ?Member $member = null,
    ) {
    }
}
