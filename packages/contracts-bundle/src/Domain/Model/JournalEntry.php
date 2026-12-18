<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ContractsBundle\Domain\Signing\JournalKind;

/**
 * A line of a contract's journal, written once and never changed: what happened, when, and to which signer.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_contract_journal')]
final class JournalEntry
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'contract_id', length: 36)]
        public readonly string $contractId,
        #[ORM\Id]
        #[ORM\Column(name: 'line', type: 'integer')]
        public readonly int $line,
        #[ORM\Column(name: 'kind', length: 16, enumType: JournalKind::class)]
        public readonly JournalKind $kind,
        #[ORM\Column(name: 'occurred_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $occurredAt,
        #[ORM\Column(name: 'signer_position', type: 'integer', nullable: true)]
        public readonly ?int $signerPosition = null,
        #[ORM\Column(name: 'detail', length: 255, nullable: true)]
        public readonly ?string $detail = null,
    ) {
    }
}
