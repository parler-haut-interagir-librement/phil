<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * One transfer of one resource: who gave it, to whom, the role the former owner keeps, when it was offered and until
 * when, and how it ended — accepted, declined, cancelled, expired, or forced by an administrator with a reason. A
 * transfer is kept once it ended, so the history of a resource shows every owner it had.
 *
 * The former owner is null when an administrator gave a resource that had no owner, or once that member was forgotten;
 * the recipient and the one who settled the transfer are null once forgotten. A forced transfer has no expiry: it
 * ended when it was made.
 */
final readonly class Transfer
{
    public function __construct(
        public string $id,
        public ResourceRef $resource,
        public ?string $from,
        public ?string $to,
        public ?string $keptRole,
        public Status $status,
        public DateTimeImmutable $offeredAt,
        public ?DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $settledAt = null,
        public ?string $settledBy = null,
        public ?string $reason = null,
    ) {
    }

    /**
     * Whether the offer still waits for the recipient's answer at that time: pending, and not expired.
     */
    public function isPendingAt(DateTimeImmutable $now): bool
    {
        return Status::Pending === $this->status && $now < $this->expiresAt;
    }

    /**
     * The transfer ended with that status, at that time, by that member, or by the library when null.
     */
    public function settled(Status $status, DateTimeImmutable $at, ?string $by): self
    {
        return new self($this->id, $this->resource, $this->from, $this->to, $this->keptRole, $status, $this->offeredAt, $this->expiresAt, $at, $by, $this->reason);
    }

    /**
     * Whether the member gave, received or settled the transfer.
     */
    public function involves(string $member): bool
    {
        return \in_array($member, [$this->from, $this->to, $this->settledBy], true);
    }

    /**
     * The transfer without the member's name, wherever it appears: the resource, the dates and the status stay.
     */
    public function withoutMember(string $member): self
    {
        return new self(
            $this->id,
            $this->resource,
            $member === $this->from ? null : $this->from,
            $member === $this->to ? null : $this->to,
            $this->keptRole,
            $this->status,
            $this->offeredAt,
            $this->expiresAt,
            $this->settledAt,
            $member === $this->settledBy ? null : $this->settledBy,
            $this->reason,
        );
    }

    /**
     * The transfer as plain values, for an export or an API: dates in ISO 8601.
     *
     * @return array{id: string, resource: string, from: ?string, to: ?string, kept_role: ?string, status: string, offered_at: string, expires_at: ?string, settled_at: ?string, settled_by: ?string, reason: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'resource' => $this->resource->key(),
            'from' => $this->from,
            'to' => $this->to,
            'kept_role' => $this->keptRole,
            'status' => $this->status->value,
            'offered_at' => $this->offeredAt->format(DateTimeInterface::ATOM),
            'expires_at' => $this->expiresAt?->format(DateTimeInterface::ATOM),
            'settled_at' => $this->settledAt?->format(DateTimeInterface::ATOM),
            'settled_by' => $this->settledBy,
            'reason' => $this->reason,
        ];
    }
}
