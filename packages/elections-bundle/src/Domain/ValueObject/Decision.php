<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\DecisionRole;

/**
 * A line of the journal of an election: what was decided, when, in what role and by which member — none for the
 * schedule — about which candidacy, and with which public reason. The journal is written with the election, in the
 * same write, and is never changed but to forget an erased member.
 */
final readonly class Decision
{
    public function __construct(
        public DecisionKind $kind,
        public DecisionRole $role,
        public ?string $actor,
        public DateTimeImmutable $decidedAt,
        public ?string $candidacyId = null,
        public ?string $note = null,
    ) {
    }

    public static function byManager(DecisionKind $kind, string $member, DateTimeImmutable $decidedAt, ?string $candidacyId = null, ?string $note = null): self
    {
        return new self($kind, DecisionRole::Manager, $member, $decidedAt, $candidacyId, $note);
    }

    public static function byScrutineer(DecisionKind $kind, string $member, DateTimeImmutable $decidedAt): self
    {
        return new self($kind, DecisionRole::Scrutineer, $member, $decidedAt);
    }

    public static function bySchedule(DecisionKind $kind, DateTimeImmutable $decidedAt, ?string $candidacyId = null): self
    {
        return new self($kind, DecisionRole::Schedule, null, $decidedAt, $candidacyId);
    }

    /**
     * The line as it is shown to someone who neither manages nor scrutinizes the election: the role, not the member.
     */
    public function withoutActor(): self
    {
        return new self($this->kind, $this->role, null, $this->decidedAt, $this->candidacyId, $this->note);
    }

    /**
     * The line with an erased actor replaced by the stand-in; unchanged when another member decided.
     */
    public function forgetting(string $member, string $standIn): self
    {
        return $member === $this->actor ? new self($this->kind, $this->role, $standIn, $this->decidedAt, $this->candidacyId, $this->note) : $this;
    }
}
