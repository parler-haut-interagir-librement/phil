<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use DateTimeImmutable;
use Phil\ShareLinks\Exception\InvalidShareLink;
use SensitiveParameter;

/**
 * A named link to one resource, and to its descendants when asked, opened read-only by whoever holds its token. Only
 * the keyed hash of the token is kept: a copy of the store opens nothing. The link does not depend on the resource
 * being unpublished, so it keeps working after the resource goes live.
 */
final readonly class ShareLink
{
    /**
     * @param ?string $passwordHash   the hash `ShareLinks` made, never the password
     * @param ?int    $alertThreshold the number of openings past which the owner is told once
     *
     * @throws InvalidShareLink when the id or the label is empty or too long, the threshold is below 1, or the expiry
     *                          does not come after the creation
     */
    public function __construct(
        public string $id,
        public string $label,
        public SharedResource $resource,
        public bool $includesDescendants,
        public string $tokenHash,
        public string $createdBy,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $expiresAt,
        #[SensitiveParameter]
        public ?string $passwordHash = null,
        public ?int $alertThreshold = null,
        public ?DateTimeImmutable $alertedAt = null,
        public ?DateTimeImmutable $revokedAt = null,
        public ?string $revokedBy = null,
    ) {
        if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,255}\z/u', $id)) {
            throw InvalidShareLink::because('a link id holds 1 to 255 printable characters');
        }

        if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,200}\z/u', $label) || trim($label) !== $label) {
            throw InvalidShareLink::because('a label holds 1 to 200 printable characters, without spaces around them');
        }

        if (null !== $alertThreshold && $alertThreshold < 1) {
            throw InvalidShareLink::because('an alert threshold is at least 1');
        }

        if ($expiresAt instanceof DateTimeImmutable && $expiresAt <= $createdAt) {
            throw InvalidShareLink::because('the expiry does not come after the creation');
        }
    }

    /**
     * Revoked wins over expired: the owner's gesture is what the visitor is told.
     */
    public function status(DateTimeImmutable $at): ShareLinkStatus
    {
        if ($this->revokedAt instanceof DateTimeImmutable && $this->revokedAt <= $at) {
            return ShareLinkStatus::Revoked;
        }

        if ($this->expiresAt instanceof DateTimeImmutable && $this->expiresAt <= $at) {
            return ShareLinkStatus::Expired;
        }

        return ShareLinkStatus::Active;
    }

    public function requiresPassword(): bool
    {
        return null !== $this->passwordHash;
    }

    public function withPasswordHash(#[SensitiveParameter] string $passwordHash): self
    {
        return clone($this, ['passwordHash' => $passwordHash]);
    }

    public function revoked(string $by, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->label,
            $this->resource,
            $this->includesDescendants,
            $this->tokenHash,
            $this->createdBy,
            $this->createdAt,
            $this->expiresAt,
            $this->passwordHash,
            $this->alertThreshold,
            $this->alertedAt,
            $at,
            $by,
        );
    }

    public function alerted(DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->label,
            $this->resource,
            $this->includesDescendants,
            $this->tokenHash,
            $this->createdBy,
            $this->createdAt,
            $this->expiresAt,
            $this->passwordHash,
            $this->alertThreshold,
            $at,
            $this->revokedAt,
            $this->revokedBy,
        );
    }
}
