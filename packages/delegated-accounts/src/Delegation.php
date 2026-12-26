<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use DateTimeImmutable;
use Phil\DelegatedAccounts\Exception\InvalidDelegation;

/**
 * One account allowed to act for another, with a set of exact rights, from a start until an end. The window is
 * half-open: the delegation no longer holds at its end. A delegation is a declared link between two accounts, never an
 * impersonation: whoever acts stays named, as the `act` claim of RFC 8693 names the actor beside the subject.
 */
final readonly class Delegation
{
    /**
     * @param list<string> $rights
     */
    private function __construct(
        public string $id,
        public DelegationKind $kind,
        public string $actorId,
        public string $subjectId,
        public array $rights,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
        public bool $endUnknown,
        public ?string $context,
        public string $grantedBy,
        public DateTimeImmutable $grantedAt,
        public ?DateTimeImmutable $revokedAt = null,
        public ?string $revokedBy = null,
    ) {
    }

    /**
     * A delegation until `$endsAt`, or with no end when it is null.
     *
     * @param list<string> $rights
     *
     * @throws InvalidDelegation when an identifier is empty, a right breaks its rule, the actor is the subject, or the
     *                           end does not come after the start
     */
    public static function until(
        string $id,
        DelegationKind $kind,
        string $actorId,
        string $subjectId,
        array $rights,
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        string $grantedBy,
        DateTimeImmutable $grantedAt,
        ?string $context = null,
    ): self {
        if ($endsAt instanceof DateTimeImmutable && $endsAt <= $startsAt) {
            throw InvalidDelegation::because('the end does not come after the start');
        }

        return self::checked($id, $kind, $actorId, $subjectId, $rights, $startsAt, $endsAt, false, $grantedBy, $grantedAt, $context);
    }

    /**
     * A delegation whose source gave no end, such as a provider's incomplete answer: kept and listed, never held.
     *
     * @param list<string> $rights
     *
     * @throws InvalidDelegation when an identifier is empty, a right breaks its rule, or the actor is the subject
     */
    public static function withUnknownEnd(
        string $id,
        DelegationKind $kind,
        string $actorId,
        string $subjectId,
        array $rights,
        DateTimeImmutable $startsAt,
        string $grantedBy,
        DateTimeImmutable $grantedAt,
        ?string $context = null,
    ): self {
        return self::checked($id, $kind, $actorId, $subjectId, $rights, $startsAt, null, true, $grantedBy, $grantedAt, $context);
    }

    public function status(DateTimeImmutable $at): DelegationStatus
    {
        return match (true) {
            $this->revokedAt instanceof DateTimeImmutable && $this->revokedAt <= $at => DelegationStatus::Revoked,
            $at < $this->startsAt => DelegationStatus::Upcoming,
            $this->endUnknown => DelegationStatus::EndUnknown,
            $this->endsAt instanceof DateTimeImmutable && $this->endsAt <= $at => DelegationStatus::Expired,
            default => DelegationStatus::Active,
        };
    }

    public function holdsAt(DateTimeImmutable $at): bool
    {
        return DelegationStatus::Active === $this->status($at);
    }

    /**
     * Whether the delegation names this exact right; a pattern is never read here.
     */
    public function grants(string $right): bool
    {
        return \in_array($right, $this->rights, true);
    }

    /**
     * The moment the delegation stops holding — its end, or its revocation if that comes first —, or null when
     * neither is known.
     */
    public function effectiveEnd(): ?DateTimeImmutable
    {
        if (!$this->revokedAt instanceof DateTimeImmutable) {
            return $this->endsAt;
        }

        return $this->endsAt instanceof DateTimeImmutable ? min($this->endsAt, $this->revokedAt) : $this->revokedAt;
    }

    /**
     * Whether the delegation holds at some moment of the shift `[$from, $until)` and stops before the shift ends, so
     * that someone takes over in time. A delegation with no end, or one that outlasts the shift, does not.
     */
    public function endsDuring(DateTimeImmutable $from, DateTimeImmutable $until): bool
    {
        $end = $this->effectiveEnd();

        return !$this->endUnknown
            && $end instanceof DateTimeImmutable
            && $from < $end
            && $end < $until
            && $this->startsAt < $end;
    }

    /**
     * The same delegation revoked at `$at`; one already revoked keeps the earlier of the two revocations.
     */
    public function revoked(string $by, DateTimeImmutable $at): self
    {
        if ($this->revokedAt instanceof DateTimeImmutable && $this->revokedAt <= $at) {
            return $this;
        }

        return new self(
            $this->id,
            $this->kind,
            $this->actorId,
            $this->subjectId,
            $this->rights,
            $this->startsAt,
            $this->endsAt,
            $this->endUnknown,
            $this->context,
            $this->grantedBy,
            $this->grantedAt,
            $at,
            self::identifier($by, 'revoker'),
        );
    }

    /**
     * @param list<string> $rights
     */
    private static function checked(
        string $id,
        DelegationKind $kind,
        string $actorId,
        string $subjectId,
        array $rights,
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        bool $endUnknown,
        string $grantedBy,
        DateTimeImmutable $grantedAt,
        ?string $context,
    ): self {
        if ($actorId === $subjectId) {
            throw InvalidDelegation::because('an account cannot act for itself');
        }

        return new self(
            self::identifier($id, 'id'),
            $kind,
            self::identifier($actorId, 'actor'),
            self::identifier($subjectId, 'subject'),
            Rights::normalize($rights),
            $startsAt,
            $endsAt,
            $endUnknown,
            null === $context ? null : self::identifier($context, 'context'),
            self::identifier($grantedBy, 'grantor'),
            $grantedAt,
        );
    }

    private static function identifier(string $value, string $what): string
    {
        if ('' === trim($value) || \strlen($value) > 255) {
            throw InvalidDelegation::because(\sprintf('the %s must be between 1 and 255 bytes, not blank', $what));
        }

        return $value;
    }
}
