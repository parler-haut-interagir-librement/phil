<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\DoctrineBehaviours\Contract\SoftDeletable;
use Phil\DoctrineBehaviours\SoftDeletableEntity;

/**
 * A soft-deletable account whose address is unique among the live rows only: the test adds the partial unique index,
 * `WHERE deleted_at IS NULL`, which SQLite and PostgreSQL support.
 */
#[ORM\Entity]
#[ORM\Table(name: 'subscriber')]
class Subscriber implements SoftDeletable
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
}
