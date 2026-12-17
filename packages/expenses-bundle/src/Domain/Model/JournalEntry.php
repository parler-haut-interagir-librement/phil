<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ExpensesBundle\Domain\Claim\JournalKind;

/**
 * A line of a claim's journal, written once and never changed: what happened, when, and who did it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_expense_journal')]
#[ORM\Index(columns: ['actor'])]
final class JournalEntry
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'claim_id', length: 36)]
        public readonly string $claimId,
        #[ORM\Id]
        #[ORM\Column(name: 'line', type: 'integer')]
        public readonly int $line,
        #[ORM\Column(name: 'kind', length: 16, enumType: JournalKind::class)]
        public readonly JournalKind $kind,
        #[ORM\Column(name: 'actor', length: 255)]
        public readonly string $actor,
        #[ORM\Column(name: 'occurred_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $occurredAt,
        #[ORM\Column(name: 'detail', length: 255, nullable: true)]
        public readonly ?string $detail = null,
    ) {
    }
}
