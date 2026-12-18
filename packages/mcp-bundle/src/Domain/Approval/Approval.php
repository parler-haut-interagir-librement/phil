<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Approval;

use DateTimeImmutable;

/**
 * A person's decision on one call of a tool that writes: asked by the agent's first call, approved or denied by a
 * person, and used by the same call — same tool, same arguments, same caller — before it expires.
 */
final class Approval
{
    /**
     * @param array<array-key, mixed> $arguments what the person approves, shown to them as the agent gave it
     * @param string|null             $owner     the account the caller's token acts for, who may decide on its page
     */
    public function __construct(
        public readonly string $id,
        public readonly string $toolName,
        public readonly array $arguments,
        public readonly string $callerId,
        public readonly DateTimeImmutable $requestedAt,
        public readonly DateTimeImmutable $expiresAt,
        private ApprovalStatus $status = ApprovalStatus::Pending,
        private ?DateTimeImmutable $decidedAt = null,
        public readonly ?string $owner = null,
    ) {
    }

    public function isOwnedBy(string $owner): bool
    {
        return null !== $this->owner && hash_equals($this->owner, $owner);
    }

    public function status(): ApprovalStatus
    {
        return $this->status;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function fingerprint(): string
    {
        return ArgumentsFingerprint::of($this->arguments);
    }

    public function isFor(string $toolName, string $fingerprint, string $callerId): bool
    {
        return $toolName === $this->toolName && $callerId === $this->callerId && hash_equals($this->fingerprint(), $fingerprint);
    }

    public function hasExpiredAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->expiresAt;
    }

    /**
     * Whether the approval still stands for its call: waiting, approved or denied, and not expired.
     */
    public function isOpenAt(DateTimeImmutable $now): bool
    {
        return ApprovalStatus::Used !== $this->status && !$this->hasExpiredAt($now);
    }

    /**
     * @return bool false when it was not pending or has expired: a decision is never taken back
     */
    public function approve(DateTimeImmutable $now): bool
    {
        return $this->decide(ApprovalStatus::Approved, $now);
    }

    /**
     * @return bool false when it was not pending or has expired: a decision is never taken back
     */
    public function deny(DateTimeImmutable $now): bool
    {
        return $this->decide(ApprovalStatus::Denied, $now);
    }

    /**
     * @return bool false unless approved and not expired
     */
    public function use(DateTimeImmutable $now): bool
    {
        if (ApprovalStatus::Approved !== $this->status || $this->hasExpiredAt($now)) {
            return false;
        }

        $this->status = ApprovalStatus::Used;

        return true;
    }

    private function decide(ApprovalStatus $decision, DateTimeImmutable $now): bool
    {
        if (ApprovalStatus::Pending !== $this->status || $this->hasExpiredAt($now)) {
            return false;
        }

        $this->status = $decision;
        $this->decidedAt = $now;

        return true;
    }
}
