<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\DirectoryBundle\Domain\Enum\ClaimStatus;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Domain\ValueObject\Words;

/**
 * A person says that a listing is theirs, and what proves it; an administrator decides. A person has one claim that
 * waits on a listing at most; asking again after an answer makes another, and the former keeps its proof.
 *
 * The proof and the reason stay for a while after the answer, to settle a disagreement:
 * `ClaimRepository::forgetAnswered()` then deletes them, and the answer and its date remain.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_directory_claim')]
#[ORM\UniqueConstraint(name: 'phil_directory_claim_person', columns: ['listing_id', 'claimant', 'waiting'])]
#[ORM\Index(name: 'phil_directory_claim_claimant', columns: ['claimant'])]
#[ORM\Index(name: 'phil_directory_claim_waiting', columns: ['status', 'asked_at'])]
#[ORM\Index(name: 'phil_directory_claim_decided', columns: ['decided_at'])]
final class ListingClaim
{
    #[ORM\Id]
    #[ORM\Column(name: 'id')]
    private ClaimId $id;

    #[ORM\Column(name: 'status', length: 16, enumType: ClaimStatus::class)]
    private ClaimStatus $status = ClaimStatus::Pending;

    /** Empty rather than false once decided: a unique index lets any number of empty values through. */
    #[ORM\Column(name: 'waiting', nullable: true)]
    private ?bool $waiting = true;

    #[ORM\Column(name: 'proof', type: 'text', nullable: true)]
    private ?string $proof;

    #[ORM\Column(name: 'reason', type: 'text', nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'asked_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $askedAt;

    #[ORM\Column(name: 'decided_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    public function __construct(
        #[ORM\Column(name: 'listing_id')]
        private ListingId $listing,
        #[ORM\Column(name: 'claimant', length: 255)]
        private string $claimant,
        Words $proof,
        DateTimeImmutable $now,
    ) {
        $this->id = ClaimId::generate();
        $this->proof = $proof->text;
        $this->askedAt = $this->utc($now);
    }

    public function id(): ClaimId
    {
        return $this->id;
    }

    public function listing(): ListingId
    {
        return $this->listing;
    }

    public function claimant(): string
    {
        return $this->claimant;
    }

    public function status(): ClaimStatus
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return ClaimStatus::Pending === $this->status;
    }

    /**
     * What proves the claim, until it is forgotten.
     */
    public function proof(): ?string
    {
        return $this->proof;
    }

    /**
     * Why it was refused, for the person who asked, until it is forgotten.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    public function askedAt(): DateTimeImmutable
    {
        return $this->askedAt;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function accept(DateTimeImmutable $now): void
    {
        $this->decide(ClaimStatus::Accepted, null, $now);
    }

    public function refuse(Words $reason, DateTimeImmutable $now): void
    {
        $this->decide(ClaimStatus::Refused, $reason->text, $now);
    }

    private function decide(ClaimStatus $status, ?string $reason, DateTimeImmutable $now): void
    {
        if (!$this->isPending()) {
            throw ListingRefused::because('This claim is already decided.');
        }

        $this->status = $status;
        $this->reason = $reason;
        $this->waiting = null;
        $this->decidedAt = $this->utc($now);
    }

    private function utc(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTimezone(new DateTimeZone('UTC'));
    }
}
