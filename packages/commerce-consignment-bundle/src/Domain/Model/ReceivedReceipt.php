<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\Receipt;
use Symfony\Component\Uid\Uuid;

/**
 * A receipt the ledger wrote, by its key at its location: unique in the table, so that the same goods are never
 * received twice, even by two requests at once.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_consignment_receipt')]
#[ORM\UniqueConstraint(name: 'phil_commerce_consignment_receipt_key', columns: ['location', 'receipt_key'])]
final class ReceivedReceipt
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'location', length: 64)]
        public readonly string $location,
        #[ORM\Column(name: 'receipt_key', length: 64)]
        public readonly string $receiptKey,
        #[ORM\Column(name: 'received_at', type: 'datetime_utc_immutable')]
        private readonly DateTimeImmutable $receivedAt,
    ) {
    }

    public static function of(Receipt $receipt, DateTimeImmutable $at): self
    {
        return new self(Uuid::v7()->toRfc4122(), $receipt->location, $receipt->key, $at->setTimezone(new DateTimeZone('UTC')));
    }

    public function receivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
