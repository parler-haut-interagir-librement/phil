<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * One mark on one subject: what it says, who gave it and when, when its proof was last checked, and, once revoked, who
 * revoked it, when and why. A revoked mark is kept, so the history of a subject shows every mark it ever held.
 *
 * The claim depends on the kind: the site address for a link, the domain for a domain, the statement for a granted
 * mark, the key of the organization (`type:id`) for a membership, nothing for an automated account. The proof keeps
 * the profile address a link points back to, or the token a domain holds. An issuer is null when the library checked
 * the proof itself, when the application declared the mark on its own authority, or when the verifier was forgotten.
 */
final readonly class Mark
{
    public function __construct(
        public string $id,
        public SubjectRef $subject,
        public Kind $kind,
        public string $claim,
        public ?string $issuer,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $checkedAt,
        public ?string $proof = null,
        public ?DateTimeImmutable $revokedAt = null,
        public ?string $revokedBy = null,
        public ?string $revocationReason = null,
    ) {
    }

    /**
     * Whether the mark still stands: it was never revoked.
     */
    public function isStanding(): bool
    {
        return !$this->revokedAt instanceof DateTimeImmutable;
    }

    /**
     * The mark with its proof checked again at that time, and the proof it was found with.
     */
    public function checked(DateTimeImmutable $at, ?string $proof): self
    {
        return new self($this->id, $this->subject, $this->kind, $this->claim, $this->issuer, $this->issuedAt, $at, $proof);
    }

    /**
     * The mark revoked at that time, by that member, or by the library or the application when null, for that reason.
     */
    public function revoked(DateTimeImmutable $at, ?string $by, string $reason): self
    {
        return new self($this->id, $this->subject, $this->kind, $this->claim, $this->issuer, $this->issuedAt, $this->checkedAt, $this->proof, $at, $by, $reason);
    }

    /**
     * The mark without the member's name, as issuer or as revoker: the mark and its dates stay.
     */
    public function withoutMember(string $member): self
    {
        return new self(
            $this->id,
            $this->subject,
            $this->kind,
            $this->claim,
            $member === $this->issuer ? null : $this->issuer,
            $this->issuedAt,
            $this->checkedAt,
            $this->proof,
            $this->revokedAt,
            $member === $this->revokedBy ? null : $this->revokedBy,
            $this->revocationReason,
        );
    }

    /**
     * The mark as plain values, for an export or an API: dates in ISO 8601.
     *
     * @return array{id: string, subject: string, kind: string, claim: string, issuer: ?string, issued_at: string, checked_at: string, proof: ?string, revoked_at: ?string, revoked_by: ?string, revocation_reason: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject->key(),
            'kind' => $this->kind->value,
            'claim' => $this->claim,
            'issuer' => $this->issuer,
            'issued_at' => $this->issuedAt->format(DateTimeInterface::ATOM),
            'checked_at' => $this->checkedAt->format(DateTimeInterface::ATOM),
            'proof' => $this->proof,
            'revoked_at' => $this->revokedAt?->format(DateTimeInterface::ATOM),
            'revoked_by' => $this->revokedBy,
            'revocation_reason' => $this->revocationReason,
        ];
    }
}
