<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\TicketId;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\VenueId;

/**
 * A model of the domain, mapped as an application maps its own: two identifier columns that name no type, and a third
 * that keeps the one it names, by its string, since `Doctrine\ORM\Mapping` is the only Doctrine the domain admits.
 */
#[ORM\Entity]
final class Ticket
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public TicketId $id,
        #[ORM\Column(nullable: true)]
        public ?VenueId $venue = null,
        #[ORM\Column(type: 'string', length: 36, nullable: true)]
        public ?string $note = null,
    ) {
    }
}
