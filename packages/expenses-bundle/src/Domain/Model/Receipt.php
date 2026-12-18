<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;

/**
 * A receipt attached to a line of a claim, or an invoice attached to the whole claim. Private: only the requester,
 * the reviewers and the payer see it, as the application decides.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_expense_receipt')]
#[ORM\Index(columns: ['claim_id'])]
final class Receipt
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'claim_id', length: 36)]
        public readonly string $claimId,
        #[ORM\Column(name: 'line', type: 'integer', nullable: true)]
        public readonly ?int $line,
        #[ORM\Column(name: 'reference', length: 255)]
        public readonly string $reference,
        #[ORM\Column(name: 'name', length: 255)]
        public readonly string $name,
        #[ORM\Column(name: 'media_type', length: 32)]
        public readonly string $mediaType,
        #[ORM\Column(name: 'attached_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $attachedAt,
    ) {
    }

    public static function of(string $id, string $claimId, ?int $line, ReceiptFile $file, DateTimeImmutable $at): self
    {
        return new self($id, $claimId, $line, $file->reference, $file->name, $file->mediaType, $at);
    }

    public function file(): ReceiptFile
    {
        return new ReceiptFile($this->reference, $this->name, $this->mediaType);
    }
}
