<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\DoctrineBehaviours\Contract\SoftDeletable;
use Phil\DoctrineBehaviours\SoftDeletableEntity;

/**
 * A soft-deletable account whose address is unique across every row, deleted or not: what a plain unique constraint
 * gives. Its erasure replaces the address with one derived from its identifier.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member')]
#[ORM\UniqueConstraint(name: 'uniq_member_email', columns: ['email'])]
class Member implements SoftDeletable
{
    use SoftDeletableEntity;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 36)]
        public string $id,
        #[ORM\Column(length: 254)]
        public string $email,
    ) {
    }

    /**
     * The address no sign-up can type: under the reserved domain `.invalid`, and unique since the identifier is.
     */
    public function erase(): void
    {
        $this->email = 'erased-'.$this->id.'@invalid';
    }
}
