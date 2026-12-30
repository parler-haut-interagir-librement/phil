<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Event\MembershipCancelled;
use Phil\MembershipBundle\Domain\Event\MembershipEvent;
use Phil\MembershipBundle\Domain\Event\MembershipExtended;
use Phil\MembershipBundle\Domain\Event\MembershipGranted;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Membership\CardCode;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What changes a membership: granting, renewing, extending from its source, cancelling, attaching members, recording
 * its uses. Each change is staged in the repository, its event dispatched; the application flushes.
 *
 * Periods are counted in the organization's time zone: a calendar year ends at midnight on 1 January there.
 */
final readonly class Memberships
{
    public function __construct(
        private MembershipRepository $memberships,
        private LevelCatalog $levels,
        private DateTimeZone $timezone,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * Grants a membership from `$at` to `$endsAt`, or to the end of the level's term when none is given. Its seniority
     * starts with the member's first membership of any source.
     */
    public function grant(string $member, string $level, Source $source, DateTimeImmutable $at, ?DateTimeImmutable $endsAt = null): Membership
    {
        $grantedLevel = $this->levels->get($level);
        $start = $at->setTimezone($this->timezone);
        $joined = array_map(static fn (Membership $held): DateTimeImmutable => $held->memberSince, $this->memberships->heldBy($member));

        $membership = Membership::grant(
            Uuid::v7()->toRfc4122(),
            $member,
            $grantedLevel,
            $source,
            $start,
            $endsAt ?? $grantedLevel->term->endOf($start),
            CardCode::generate()->value,
            [] === $joined ? null : min($joined),
        );
        $this->memberships->add($membership);
        $this->dispatch(new MembershipGranted($membership->id, $member, $grantedLevel->code, $at));

        return $membership;
    }

    /**
     * Adds a period of the level's term to a membership granted by hand, bought or imported.
     */
    public function renew(string $id, DateTimeImmutable $at): Membership
    {
        $membership = $this->get($id);
        $membership->renew($this->levels->get($membership->level()), $at->setTimezone($this->timezone));
        $this->dispatch(new MembershipExtended($membership->id, $membership->member, $membership->level(), $membership->endsAt(), $at));

        return $membership;
    }

    /**
     * Grants the source's membership, or moves its end to `$endsAt` at `$level`: what each paid period of a
     * subscription does. A period already counted changes nothing, so that a fact received twice counts once.
     */
    public function extendFromSource(Source $source, string $member, string $level, ?DateTimeImmutable $endsAt, DateTimeImmutable $at): Membership
    {
        $grantedLevel = $this->levels->get($level);

        foreach ($this->memberships->fromSource($source) as $membership) {
            if (MembershipStatus::Cancelled === $membership->statusAt($at)) {
                continue;
            }

            if ($this->alreadyCounted($membership, $grantedLevel, $endsAt)) {
                return $membership;
            }

            $membership->extendTo($endsAt, $grantedLevel, $at);
            $this->dispatch(new MembershipExtended($membership->id, $membership->member, $grantedLevel->code, $endsAt, $at));

            return $membership;
        }

        return $this->grant($member, $level, $source, $at, $endsAt);
    }

    public function cancel(string $id, DateTimeImmutable $at): Membership
    {
        $membership = $this->get($id);
        $membership->cancel($at);
        $this->dispatch(new MembershipCancelled($membership->id, $membership->member, $membership->level(), $at));

        return $membership;
    }

    /**
     * Cancels the memberships of one source only — the subscription that ended —, leaving the member's others alone.
     *
     * @return list<Membership> the memberships cancelled
     */
    public function endFromSource(Source $source, DateTimeImmutable $at): array
    {
        $cancelled = [];

        foreach ($this->memberships->fromSource($source) as $membership) {
            $status = $membership->statusAt($at);

            if (MembershipStatus::Cancelled === $status || MembershipStatus::Expired === $status) {
                continue;
            }

            $membership->cancel($at);
            $this->dispatch(new MembershipCancelled($membership->id, $membership->member, $membership->level(), $at));
            $cancelled[] = $membership;
        }

        return $cancelled;
    }

    /**
     * Attaches a member to a membership whose level attaches members: a child to a family's, an employee to an
     * organization's.
     */
    public function attach(string $id, string $member, DateTimeImmutable $at): AttachedMember
    {
        if ('' === $member || \strlen($member) > 255) {
            throw MembershipRefused::invalidMember();
        }

        $membership = $this->get($id);
        $level = $this->levels->get($membership->level());

        if (0 === $level->attachedMembers) {
            throw MembershipRefused::noAttachedMembers($level->code);
        }

        $attached = $this->memberships->attachedTo($id);

        if ($member === $membership->member || [] !== array_filter($attached, static fn (AttachedMember $other): bool => $other->member === $member)) {
            throw MembershipRefused::alreadyAttached($id);
        }

        if (\count($attached) >= $level->attachedMembers) {
            throw MembershipRefused::attachedMembersFull($id, $level->attachedMembers);
        }

        $attachment = new AttachedMember($id, $member, $at);
        $this->memberships->attach($attachment);

        return $attachment;
    }

    public function detach(string $id, string $member): void
    {
        foreach ($this->memberships->attachedTo($id) as $attached) {
            if ($attached->member === $member) {
                $this->memberships->detach($attached);
            }
        }
    }

    /**
     * Records a use of a membership in good standing for `$beneficiary`: within the level's count of uses, for its
     * holder or attached members unless it is transferable, and, without parallel use, never over the time of another
     * use.
     *
     * @param string $usage what the use is, as the application names it: a ticket, a booking, an order line
     */
    public function recordUse(string $id, string $usage, string $beneficiary, DateTimeImmutable $at, ?DateTimeImmutable $validFrom = null, ?DateTimeImmutable $validUntil = null): MembershipUse
    {
        foreach (['use' => $usage, 'beneficiary' => $beneficiary] as $what => $reference) {
            if (1 !== preg_match('/\A.{0,255}\z/us', $reference)) {
                throw MembershipRefused::referenceTooLong($what);
            }
        }

        $membership = $this->get($id);
        $status = $membership->statusAt($at);

        if (!$status->inGoodStanding()) {
            throw MembershipRefused::status($id, $status, 'serve a use');
        }

        $level = $this->levels->get($membership->level());

        if (null !== $level->uses && $membership->uses() >= $level->uses) {
            throw MembershipRefused::usesExhausted($id, $level->uses);
        }

        if (!$level->transferable && !$this->servesMember($membership, $beneficiary)) {
            throw MembershipRefused::notTransferable($level->code);
        }

        if ($validFrom instanceof DateTimeImmutable && $validUntil instanceof DateTimeImmutable && $validUntil <= $validFrom) {
            throw MembershipRefused::endBeforeStart();
        }

        foreach ($this->memberships->usesOf($id) as $use) {
            if ($use->usage === $usage) {
                throw MembershipRefused::usageTaken($id, $usage);
            }

            if (!$level->parallelUse && $validFrom instanceof DateTimeImmutable && $validUntil instanceof DateTimeImmutable && $use->overlaps($validFrom, $validUntil)) {
                throw MembershipRefused::usedInParallel($id);
            }
        }

        $use = new MembershipUse($id, $usage, $beneficiary, $at, $validFrom, $validUntil);
        $this->memberships->addUse($use);
        $membership->countUse(1);

        return $use;
    }

    /**
     * Gives a use back: a ticket refunded, a booking cancelled. Nothing happens for a use never recorded, or already
     * given back.
     */
    public function releaseUse(string $id, string $usage): void
    {
        $membership = $this->get($id);

        foreach ($this->memberships->usesOf($id) as $use) {
            if ($use->usage === $usage && $use->release()) {
                $this->memberships->removeUse($use);
                $membership->countUse(-1);
            }
        }
    }

    private function get(string $id): Membership
    {
        return $this->memberships->find($id) ?? throw MembershipRefused::unknown($id);
    }

    private function alreadyCounted(Membership $membership, MembershipLevel $level, ?DateTimeImmutable $endsAt): bool
    {
        $currentEnd = $membership->endsAt();

        return $membership->level() === $level->code && $endsAt instanceof DateTimeImmutable && $currentEnd instanceof DateTimeImmutable && $endsAt <= $currentEnd;
    }

    private function servesMember(Membership $membership, string $beneficiary): bool
    {
        if ($beneficiary === $membership->member) {
            return true;
        }

        return array_any($this->memberships->attachedTo($membership->id), static fn (AttachedMember $attached): bool => $attached->member === $beneficiary);
    }

    private function dispatch(MembershipEvent $event): void
    {
        $this->dispatcher?->dispatch($event);
    }
}
