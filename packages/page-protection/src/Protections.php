<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use DateTimeImmutable;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Exception\ReservedFact;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Contract\JournalInterface;
use Phil\PageProtection\Contract\ProtectionStoreInterface;
use Phil\PageProtection\Event\PageProtected;
use Phil\PageProtection\Event\ProtectionExpired;
use Phil\PageProtection\Event\ProtectionLifted;
use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Exception\ProtectionRefused;
use Phil\PageProtection\Exception\UnknownProtection;
use Phil\Rules\Exception\LimitExceeded;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Protects a page, changes or lifts its protection, purges the ended ones and erases a member, each change in the
 * journal.
 *
 * Nobody keeps others from what they cannot do: protecting asks to pass the level of the people who protect — the
 * strictest by default, or a level named —, the level set, and the level of the protection in place. A protection kept
 * at a level that left the catalogue is changed or lifted only by a person of the strictest level.
 *
 * Keeps nothing from one call to the next: one instance serves every request of a worker.
 */
final readonly class Protections
{
    public const int DEFAULT_PURGE = 500;

    public const int MAX_PURGE = 1000;

    private string $protectors;

    /**
     * @param ?string $protectors the level of the people who protect, the strictest of the catalogue when null
     *
     * @throws InvalidProtection when the level of the people who protect is not in the catalogue
     */
    public function __construct(
        private ProtectionStoreInterface $store,
        private JournalInterface $journal,
        private Levels $levels,
        private Entitlements $entitlements,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?string $protectors = null,
    ) {
        if (null !== $protectors && !$levels->has($protectors)) {
            throw InvalidProtection::because(\sprintf('the level "%s" of the people who protect is not in the catalogue', $protectors));
        }

        $this->protectors = $protectors ?? $levels->strictest()->name;
    }

    /**
     * Protects the gesture on the page at the level, or changes the protection in place.
     *
     * @param array<string, mixed> $facts the application's own facts for the rules
     *
     * @throws InvalidProtection when a value is out of its bounds, the level is not in the catalogue, the end is not
     *                           after now, or a gesture other than editing cascades
     * @throws ProtectionRefused when the member does not pass a level it asks
     * @throws ReservedFact      when a fact takes a name the library sets
     * @throws LimitExceeded     when a rule needs more evaluations than its limits allow
     */
    public function protect(
        string $subject,
        Gesture $gesture,
        string $level,
        string $reason,
        Viewer $actor,
        ?DateTimeImmutable $until = null,
        bool $cascade = false,
        array $facts = [],
    ): Protection {
        $now = $this->clock->now();

        if (!$this->levels->has($level)) {
            throw InvalidProtection::because(\sprintf('the level "%s" is not in the catalogue', $level));
        }

        if ($until instanceof DateTimeImmutable && $until <= $now) {
            throw InvalidProtection::because('the end of a protection must be after now');
        }

        $member = $this->member($actor);
        $protection = new Protection($subject, $gesture, $level, $reason, $member, $now, $until, $cascade);
        $current = $this->store->find($subject, $gesture);
        $this->authorize($actor, $now, $facts, $level, $current);

        $this->store->save($protection);
        $this->journal->record(new JournalEntry(
            $subject,
            $gesture,
            $current instanceof Protection ? JournalAction::Changed : JournalAction::Protected,
            $now,
            $protection->reason,
            $member,
            $level,
            $until,
            $cascade,
        ));
        $this->events?->dispatch(new PageProtected($subject, $gesture, $level, $member, $current instanceof Protection));

        return $protection;
    }

    /**
     * Lifts the protection of the gesture on the page.
     *
     * @param array<string, mixed> $facts the application's own facts for the rules
     *
     * @throws InvalidProtection when the subject or the reason is out of its bounds
     * @throws UnknownProtection when no protection guards the gesture on the page
     * @throws ProtectionRefused when the member does not pass a level it asks
     * @throws ReservedFact      when a fact takes a name the library sets
     * @throws LimitExceeded     when a rule needs more evaluations than its limits allow
     */
    public function lift(string $subject, Gesture $gesture, string $reason, Viewer $actor, array $facts = []): void
    {
        Subject::check($subject);
        $reason = Protection::reason($reason);
        $member = $this->member($actor);
        $current = $this->store->find($subject, $gesture);

        if (!$current instanceof Protection) {
            throw UnknownProtection::of($gesture);
        }

        $now = $this->clock->now();
        $this->authorize($actor, $now, $facts, null, $current);

        $this->store->remove($subject, $gesture);
        $this->journal->record(new JournalEntry($subject, $gesture, JournalAction::Lifted, $now, $reason, $member, $current->level));
        $this->events?->dispatch(new ProtectionLifted($subject, $gesture, $member));
    }

    /**
     * Removes up to `$limit` protections that reached their end, each with its line in the journal, and says how many.
     *
     * @throws InvalidProtection when the limit is not between 1 and 1 000
     */
    public function purgeExpired(int $limit = self::DEFAULT_PURGE): int
    {
        if ($limit < 1 || $limit > self::MAX_PURGE) {
            throw InvalidProtection::because(\sprintf('a purge removes between 1 and %d protections', self::MAX_PURGE));
        }

        $now = $this->clock->now();
        $expired = $this->store->expired($now, $limit);

        foreach ($expired as $protection) {
            $this->store->remove($protection->subject, $protection->gesture);
            $this->journal->record(new JournalEntry(
                $protection->subject,
                $protection->gesture,
                JournalAction::Expired,
                $now,
                $protection->reason,
                null,
                $protection->level,
                $protection->until,
                $protection->cascade,
            ));
            $this->events?->dispatch(new ProtectionExpired($protection->subject, $protection->gesture));
        }

        return \count($expired);
    }

    /**
     * Gives what a member set and did to a replacement identifier, in the store and the journal: the protections stay.
     * Says how many protections and lines changed. The reasons are left as written: a name in one outlives the erasure.
     *
     * @throws InvalidProtection when an identifier is not one
     */
    public function forgetMember(string $member, string $replacement): int
    {
        Protection::actor($member);
        Protection::actor($replacement);

        return $this->store->replaceMember($member, $replacement) + $this->journal->replaceMember($member, $replacement);
    }

    /**
     * The journal of a subject, the oldest line first.
     *
     * @return list<JournalEntry>
     *
     * @throws InvalidProtection when the subject is not an identifier
     */
    public function journalOf(string $subject): array
    {
        return $this->journal->of(Subject::check($subject));
    }

    /**
     * @throws ProtectionRefused when the actor is not signed in
     * @throws InvalidProtection when the identifier is not one
     */
    private function member(Viewer $actor): string
    {
        if (null === $actor->id) {
            throw ProtectionRefused::anonymous();
        }

        return Protection::actor($actor->id);
    }

    /**
     * @param array<string, mixed> $facts
     *
     * @throws ProtectionRefused when the member does not pass one of the levels
     */
    private function authorize(Viewer $actor, DateTimeImmutable $now, array $facts, ?string $level, ?Protection $current): void
    {
        $judge = new LevelJudge($this->levels, $this->entitlements, $actor, $now, $facts);
        $asked = [$this->protectors];

        if (null !== $level) {
            $asked[] = $level;
        }

        if ($current instanceof Protection) {
            // A level that left the catalogue is changed only by a person of the strictest level.
            $asked[] = $this->levels->has($current->level) ? $current->level : $this->levels->strictest()->name;
        }

        foreach ($asked as $name) {
            if (!$judge->passes($name)) {
                throw ProtectionRefused::level($name);
            }
        }
    }
}
