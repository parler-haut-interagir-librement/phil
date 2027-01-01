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
 * A person says that a listing is theirs, and what proves it; an administrator decides. A person has one claim on a
 * listing at most: asking again after a refusal opens the same one.
 *
 * The proof is kept as long as the claim waits, and no longer: once decided, it has served.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_directory_claim')]
#[ORM\UniqueConstraint(name: 'phil_directory_claim_person', columns: ['listing_id', 'claimant'])]
#[ORM\Index(name: 'phil_directory_claim_claimant', columns: ['claimant'])]
#[ORM\Index(name: 'phil_directory_claim_waiting', columns: ['status', 'asked_at'])]
final class ListingClaim
{
    #[ORM\Id]
    #[ORM\Column(name: 'id')]
    private ClaimId $id;

    #[ORM\Column(name: 'status', length: 16, enumType: ClaimStatus::class)]
    private ClaimStatus $status = ClaimStatus::Pending;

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
     * What proves the claim, while it waits.
     */
    public function proof(): ?string
    {
        return $this->proof;
    }

    /**
     * Why it was refused, for the person who asked.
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

    /**
     * Asks again, once the last answer is known.
     */
    public function askAgain(Words $proof, DateTimeImmutable $now): void
    {
        if ($this->isPending()) {
            throw ListingRefused::because('This claim already waits for an administrator.');
        }

        $this->status = ClaimStatus::Pending;
        $this->proof = $proof->text;
        $this->reason = null;
        $this->askedAt = $this->utc($now);
        $this->decidedAt = null;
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
        $this->proof = null;
        $this->decidedAt = $this->utc($now);
    }

    private function utc(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTimezone(new DateTimeZone('UTC'));
    }
}
