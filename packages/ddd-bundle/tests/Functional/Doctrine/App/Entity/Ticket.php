<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Doctrine\App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\TicketId;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\VenueId;

/**
 * Two identifier columns that name no type, and a third that keeps the one it names.
 */
#[ORM\Entity]
class Ticket
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public TicketId $id,
        #[ORM\Column(nullable: true)]
        public ?VenueId $venue = null,
        #[ORM\Column(type: Types::STRING, length: 36, nullable: true)]
        public ?string $note = null,
    ) {
    }
}
