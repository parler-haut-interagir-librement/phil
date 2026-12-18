<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Membership\SourceKind;

/**
 * A member's membership at one level, from one source.
 *
 * Two dates keep its seniority, as a register of members needs them: the day the member first joined, and the start
 * of the run never interrupted beyond a grace period. Its status is computed from its dates at any instant, never
 * stored.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_membership')]
#[ORM\Index(columns: ['member'])]
#[ORM\Index(columns: ['source_kind', 'source_reference'])]
#[ORM\Index(columns: ['ends_at'])]
#[ORM\UniqueConstraint(columns: ['card_code'])]
final class Membership
{
    #[ORM\Column(name: 'level', length: 64)]
    private string $level;

    #[ORM\Column(name: 'renewals', type: 'integer')]
    private int $renewals = 0;

    #[ORM\Column(name: 'grace_ends_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $graceEndsAt;

    #[ORM\Column(name: 'cancelled_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(name: 'uses', type: 'integer')]
    private int $uses = 0;

    /** The end the last renewal reminder was about: a renewal moves the end, and the next reminder is due again. */
    #[ORM\Column(name: 'reminded_for', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedFor = null;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'member', length: 255)]
        public readonly string $member,
        #[ORM\Column(name: 'source_kind', length: 16, enumType: SourceKind::class)]
        public readonly SourceKind $sourceKind,
        #[ORM\Column(name: 'source_reference', length: 255, nullable: true)]
        public readonly ?string $sourceReference,
        #[ORM\Column(name: 'member_since', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $memberSince,
        #[ORM\Column(name: 'card_code', length: 32)]
        public readonly string $cardCode,
        MembershipLevel $level,
        #[ORM\Column(name: 'continuous_since', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $continuousSince,
        #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $endsAt,
    ) {
        $this->level = $level->code;
        $this->graceEndsAt = $this->endsAt instanceof DateTimeImmutable ? $level->graceEnd($this->endsAt) : null;
    }

    /**
     * @param DateTimeImmutable|null $end         `null` for a membership that never ends
     * @param DateTimeImmutable|null $memberSince when the member first joined, through another membership; the start
     *                                            when later or unknown
     */
    public static function grant(string $id, string $member, MembershipLevel $level, Source $source, DateTimeImmutable $start, ?DateTimeImmutable $end, string $cardCode, ?DateTimeImmutable $memberSince = null): self
    {
        if ('' === $member || \strlen($member) > 255) {
            throw MembershipRefused::invalidMember();
        }

        if ($end instanceof DateTimeImmutable && $end <= $start) {
            throw MembershipRefused::endBeforeStart();
        }

        $since = min($start, $memberSince ?? $start);

        return new self($id, $member, $source->kind, $source->reference, $since, $cardCode, $level, $start, $end);
    }

    public function statusAt(DateTimeImmutable $at): MembershipStatus
    {
        if ($this->cancelledAt instanceof DateTimeImmutable && $this->cancelledAt <= $at) {
            return MembershipStatus::Cancelled;
        }

        if ($at < $this->continuousSince) {
            // Before the current run: an earlier run, whose history is not kept, reads as expired.
            return $at < $this->memberSince ? MembershipStatus::Pending : MembershipStatus::Expired;
        }

        if (!$this->endsAt instanceof DateTimeImmutable || $at < $this->endsAt) {
            return $this->isFirstPeriod() ? MembershipStatus::New : MembershipStatus::Current;
        }

        return $this->graceEndsAt instanceof DateTimeImmutable && $at < $this->graceEndsAt ? MembershipStatus::Grace : MembershipStatus::Expired;
    }

    public function inGoodStandingAt(DateTimeImmutable $at): bool
    {
        return $this->statusAt($at)->inGoodStanding();
    }

    /**
     * Moves the end to `$end`, at `$level`. Within the grace period the run goes on, the new period starting where the
     * last one ended; after it, a new run starts now. The day the member first joined never moves.
     */
    public function extendTo(?DateTimeImmutable $end, MembershipLevel $level, DateTimeImmutable $at): void
    {
        $status = $this->statusAt($at);

        if (MembershipStatus::Cancelled === $status) {
            throw MembershipRefused::status($this->id, $status, 'be extended');
        }

        $start = $this->renewalStart($status, $at);

        if ($end instanceof DateTimeImmutable && $end <= $start) {
            throw MembershipRefused::endBeforeStart();
        }

        if (MembershipStatus::Expired === $status) {
            $this->continuousSince = $start;
        }

        ++$this->renewals;
        $this->level = $level->code;
        $this->endsAt = $end;
        $this->graceEndsAt = $end instanceof DateTimeImmutable ? $level->graceEnd($end) : null;
    }

    /**
     * Adds a period of the level's term: from the end within the grace period, from now after it.
     */
    public function renew(MembershipLevel $level, DateTimeImmutable $at): void
    {
        if (SourceKind::Subscription === $this->sourceKind) {
            throw MembershipRefused::drivenBySource($this->id);
        }

        if (!$this->endsAt instanceof DateTimeImmutable) {
            throw MembershipRefused::lifetime($this->id);
        }

        $this->extendTo($level->term->endOf($this->renewalStart($this->statusAt($at), $at)), $level, $at);
    }

    public function cancel(DateTimeImmutable $at): void
    {
        $status = $this->statusAt($at);

        if (MembershipStatus::Cancelled === $status || MembershipStatus::Expired === $status) {
            throw MembershipRefused::status($this->id, $status, 'be cancelled');
        }

        $this->cancelledAt = $at;
    }

    /**
     * Counts one use more, or one less when a use is released.
     */
    public function countUse(int $change): void
    {
        $this->uses = max(0, $this->uses + $change);
    }

    public function markReminded(): void
    {
        $this->remindedFor = $this->endsAt;
    }

    public function remindedForCurrentEnd(): bool
    {
        return $this->remindedFor instanceof DateTimeImmutable && $this->remindedFor->getTimestamp() === $this->endsAt?->getTimestamp();
    }

    public function level(): string
    {
        return $this->level;
    }

    public function source(): Source
    {
        return Source::of($this->sourceKind, $this->sourceReference);
    }

    public function continuousSince(): DateTimeImmutable
    {
        return $this->continuousSince;
    }

    public function renewals(): int
    {
        return $this->renewals;
    }

    public function endsAt(): ?DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function graceEndsAt(): ?DateTimeImmutable
    {
        return $this->graceEndsAt;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function uses(): int
    {
        return $this->uses;
    }

    /**
     * The first period the member ever held: never renewed, in a run that started the day they joined.
     */
    private function isFirstPeriod(): bool
    {
        return 0 === $this->renewals && $this->continuousSince->getTimestamp() === $this->memberSince->getTimestamp();
    }

    /**
     * Where the next period starts: now after the grace period, else where the current one ends.
     */
    private function renewalStart(MembershipStatus $status, DateTimeImmutable $at): DateTimeImmutable
    {
        return MembershipStatus::Expired === $status ? $at : $this->endsAt ?? $this->continuousSince;
    }
}
