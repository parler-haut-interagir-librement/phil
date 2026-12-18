<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Signing\SigningToken;

/**
 * One signer of a contract, at their place in the signing order.
 *
 * Their link holds a token whose hash only is kept; it opens nothing once they sign or decline, and a reminder
 * replaces it. Their signature is their name typed, the hash of the document they saw, and where it came from.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_contract_signer')]
#[ORM\Index(columns: ['reference'])]
#[ORM\UniqueConstraint(columns: ['token_hash'])]
final class Signer
{
    #[ORM\Column(name: 'token_hash', length: 64, nullable: true)]
    private ?string $tokenHash = null;

    #[ORM\Column(name: 'requested_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $requestedAt = null;

    #[ORM\Column(name: 'opened_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $openedAt = null;

    #[ORM\Column(name: 'signed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $signedAt = null;

    #[ORM\Column(name: 'signed_name', length: 255, nullable: true)]
    private ?string $signedName = null;

    #[ORM\Column(name: 'signed_hash', length: 64, nullable: true)]
    private ?string $signedHash = null;

    #[ORM\Column(name: 'declined_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $declinedAt = null;

    #[ORM\Column(name: 'decline_reason', length: 255, nullable: true)]
    private ?string $declineReason = null;

    #[ORM\Column(name: 'ip', length: 45, nullable: true)]
    private ?string $ip = null;

    #[ORM\Column(name: 'user_agent', length: 512, nullable: true)]
    private ?string $userAgent = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'contract_id', length: 36)]
        public readonly string $contractId,
        #[ORM\Id]
        #[ORM\Column(name: 'position', type: 'integer')]
        public readonly int $position,
        #[ORM\Column(name: 'role', length: 32)]
        public readonly string $role,
        #[ORM\Column(name: 'name', length: 255)]
        public readonly string $name,
        #[ORM\Column(name: 'email', length: 255)]
        public readonly string $email,
        #[ORM\Column(name: 'reference', length: 255, nullable: true)]
        public readonly ?string $reference,
    ) {
    }

    public static function of(string $contractId, int $position, string $role, SignerDetails $details): self
    {
        return new self($contractId, $position, $role, $details->name, $details->email, $details->reference);
    }

    /**
     * Gives the signer a new link; the previous one, if any, opens nothing more.
     */
    public function issue(SigningToken $token, DateTimeImmutable $at): void
    {
        $this->tokenHash = $token->hash();
        $this->requestedAt = $at;
    }

    /**
     * @return bool whether this is the first time the signer opens the document
     */
    public function open(DateTimeImmutable $at): bool
    {
        if ($this->openedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->openedAt = $at;

        return true;
    }

    public function sign(string $typedName, string $documentHash, Evidence $evidence, DateTimeImmutable $at): void
    {
        if ('' === trim($typedName) || mb_strlen($typedName) > 255) {
            throw ContractRefused::invalidSignature();
        }

        $this->signedAt = $at;
        $this->signedName = $typedName;
        $this->signedHash = $documentHash;
        $this->keep($evidence);
        $this->revoke();
    }

    public function decline(?string $reason, Evidence $evidence, DateTimeImmutable $at): void
    {
        if (null !== $reason && ('' === trim($reason) || mb_strlen($reason) > 255)) {
            throw ContractRefused::invalidReason();
        }

        $this->declinedAt = $at;
        $this->declineReason = $reason;
        $this->keep($evidence);
        $this->revoke();
    }

    /**
     * Closes the signer's link: the contract was signed, declined, withdrawn or expired.
     */
    public function revoke(): void
    {
        $this->tokenHash = null;
    }

    public function hasSigned(): bool
    {
        return $this->signedAt instanceof DateTimeImmutable;
    }

    public function hasLink(): bool
    {
        return null !== $this->tokenHash;
    }

    public function requestedAt(): ?DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function openedAt(): ?DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function signedAt(): ?DateTimeImmutable
    {
        return $this->signedAt;
    }

    public function signedName(): ?string
    {
        return $this->signedName;
    }

    public function signedHash(): ?string
    {
        return $this->signedHash;
    }

    public function declinedAt(): ?DateTimeImmutable
    {
        return $this->declinedAt;
    }

    public function declineReason(): ?string
    {
        return $this->declineReason;
    }

    public function ip(): ?string
    {
        return $this->ip;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    private function keep(Evidence $evidence): void
    {
        $this->ip = $evidence->ip;
        $this->userAgent = $evidence->userAgent;
    }
}
