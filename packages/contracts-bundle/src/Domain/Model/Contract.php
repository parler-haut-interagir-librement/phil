<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;

/**
 * A contract drafted from one version of a template, for a party the application names.
 *
 * Its document is rendered once and fixed with its SHA-256: every signer signs that hash, and a corrected draft is a
 * new contract. Its status is
 * computed from its dates at any instant, never stored.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_contract')]
#[ORM\Index(columns: ['party'])]
#[ORM\Index(columns: ['signing_deadline'])]
#[ORM\Index(columns: ['ends_at'])]
final class Contract
{
    #[ORM\Column(name: 'sent_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[ORM\Column(name: 'signing_deadline', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $signingDeadline = null;

    #[ORM\Column(name: 'completed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $completedAt = null;

    #[ORM\Column(name: 'declined_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $declinedAt = null;

    /** Set once, by the follow-up that records the expiry; the status is expired from the deadline on regardless. */
    #[ORM\Column(name: 'expired_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $expiredAt = null;

    #[ORM\Column(name: 'terminated_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $terminatedAt = null;

    #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $endsAt = null;

    #[ORM\Column(name: 'renewals', type: 'integer')]
    private int $renewals = 0;

    /** The end the last ending reminder was about: a renewal moves the end, and the next reminder is due again. */
    #[ORM\Column(name: 'reminded_for', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedFor = null;

    #[ORM\Column(name: 'journal_length', type: 'integer')]
    private int $journalLength = 0;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'template', length: 64)]
        public readonly string $template,
        #[ORM\Column(name: 'template_version', type: 'integer')]
        public readonly int $templateVersion,
        #[ORM\Column(name: 'title', length: 255)]
        public readonly string $title,
        #[ORM\Column(name: 'party', length: 255)]
        public readonly string $party,
        #[ORM\Column(name: 'format', length: 16, enumType: DocumentFormat::class)]
        public readonly DocumentFormat $format,
        #[ORM\Column(name: 'signing_order', length: 16, enumType: SigningOrder::class)]
        public readonly SigningOrder $signingOrder,
        #[ORM\Column(name: 'signing_days', type: 'integer')]
        public readonly int $signingDays,
        #[ORM\Column(name: 'term_months', type: 'integer', nullable: true)]
        public readonly ?int $termMonths,
        #[ORM\Column(name: 'drafted_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $draftedAt,
        #[ORM\Column(name: 'document', type: 'text')]
        public readonly string $document,
        #[ORM\Column(name: 'document_hash', length: 64)]
        public readonly string $documentHash,
    ) {
    }

    public static function draft(string $id, ContractTemplate $template, string $party, string $document, DateTimeImmutable $at): self
    {
        if ('' === $party || \strlen($party) > 255) {
            throw ContractRefused::invalidParty();
        }

        return new self($id, $template->code, $template->version, $template->title, $party, $template->format, $template->order, $template->signingDays, $template->termMonths, $at, $document, hash('sha256', $document));
    }

    public function statusAt(DateTimeImmutable $at): ContractStatus
    {
        return match (true) {
            $this->terminatedAt instanceof DateTimeImmutable => ContractStatus::Terminated,
            $this->declinedAt instanceof DateTimeImmutable => ContractStatus::Declined,
            $this->completedAt instanceof DateTimeImmutable => $this->endsAt instanceof DateTimeImmutable && $this->endsAt <= $at ? ContractStatus::Ended : ContractStatus::InForce,
            !$this->signingDeadline instanceof DateTimeImmutable => ContractStatus::Draft,
            $this->signingDeadline <= $at => ContractStatus::Expired,
            default => ContractStatus::Sent,
        };
    }

    public function send(DateTimeImmutable $at): void
    {
        $this->expect(ContractStatus::Draft, $at, 'be sent');
        $this->sentAt = $at;
        $this->signingDeadline = $at->modify(\sprintf('+%d days', $this->signingDays));
    }

    public function complete(DateTimeImmutable $at): void
    {
        $this->expect(ContractStatus::Sent, $at, 'be completed');
        $this->completedAt = $at;
        $this->endsAt = null === $this->termMonths ? null : $at->modify(\sprintf('+%d months', $this->termMonths));
    }

    public function decline(DateTimeImmutable $at): void
    {
        $this->expect(ContractStatus::Sent, $at, 'be declined');
        $this->declinedAt = $at;
    }

    /**
     * Records the expiry once: the follow-up then tells it, and leaves the contract alone.
     */
    public function expire(DateTimeImmutable $at): void
    {
        if ($this->expiredAt instanceof DateTimeImmutable) {
            throw ContractRefused::status($this->id, ContractStatus::Expired, 'expire again');
        }

        $this->expect(ContractStatus::Expired, $at, 'expire');
        $this->expiredAt = $at;
    }

    /**
     * Withdraws a contract awaiting signatures, or terminates one in force.
     */
    public function terminate(DateTimeImmutable $at): void
    {
        $status = $this->statusAt($at);

        if (ContractStatus::Sent !== $status && ContractStatus::InForce !== $status) {
            throw ContractRefused::status($this->id, $status, 'be terminated');
        }

        $this->terminatedAt = $at;
    }

    /**
     * Moves the end of a contract in force by `$months`, from its current end: a renewal before the end keeps the
     * contract continuous.
     */
    public function renew(int $months, DateTimeImmutable $at): void
    {
        $this->expect(ContractStatus::InForce, $at, 'be renewed');

        if (!$this->endsAt instanceof DateTimeImmutable) {
            throw ContractRefused::noTerm($this->id);
        }

        if ($months < 1 || $months > 120) {
            throw ContractRefused::invalidRenewal();
        }

        $this->endsAt = $this->endsAt->modify(\sprintf('+%d months', $months));
        ++$this->renewals;
    }

    public function markEndingReminded(): void
    {
        $this->remindedFor = $this->endsAt;
    }

    public function remindedForCurrentEnd(): bool
    {
        return $this->endsAt instanceof DateTimeImmutable && $this->remindedFor?->getTimestamp() === $this->endsAt->getTimestamp();
    }

    /**
     * The number of the contract's next journal line, so that lines written in the same second keep their order.
     */
    public function nextJournalLine(): int
    {
        return ++$this->journalLength;
    }

    public function sentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function signingDeadline(): ?DateTimeImmutable
    {
        return $this->signingDeadline;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function declinedAt(): ?DateTimeImmutable
    {
        return $this->declinedAt;
    }

    public function expiredAt(): ?DateTimeImmutable
    {
        return $this->expiredAt;
    }

    public function terminatedAt(): ?DateTimeImmutable
    {
        return $this->terminatedAt;
    }

    public function endsAt(): ?DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function renewals(): int
    {
        return $this->renewals;
    }

    private function expect(ContractStatus $expected, DateTimeImmutable $at, string $what): void
    {
        $status = $this->statusAt($at);

        if ($expected !== $status) {
            throw ContractRefused::status($this->id, $status, $what);
        }
    }
}
