<?php

declare(strict_types=1);

namespace Phil\Reputation;

use DateTimeImmutable;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\SelfRecognitionRefused;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The reputation peers give: recognitions under the daily cap, withdrawn exactly, corrections by a moderator with a
 * reason, a private "not helpful", and serial voting annulled for the day.
 *
 * The points are never stored: they are read from the ledger, day after day, each day adding its capped points up to
 * the cap and its other points, the total never falling under the floor. A recognition withdrawn, or a voter forgotten,
 * therefore takes back exactly what it gave, and lets a recognition the cap had held back count.
 *
 * Nothing here takes points away on a peer's word: there is no downvote, a "not helpful" is a private signal to the
 * author, and only a moderator's correction lowers a reputation.
 *
 * The service holds no state between calls: one instance serves every request of a worker. Two recognitions of the
 * same member at once may both pass the serial voting check; the application serializes them, with a lock per member,
 * where that matters.
 */
final readonly class Reputation
{
    public const int MAX_HISTORY = 500;

    public function __construct(
        private ReputationRules $rules,
        private ReputationStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function rules(): ReputationRules
    {
        return $this->rules;
    }

    public function standingOf(string $member): Standing
    {
        $member = Identifier::member($member);
        [$points, $earnedToday] = $this->fold($this->store->entriesOf($member));

        return new Standing($member, $points, $earnedToday, $this->rules->dailyCap - $earnedToday);
    }

    public function pointsOf(string $member): int
    {
        return $this->standingOf($member)->points;
    }

    /**
     * Records that a peer recognized the member's contribution, once per peer, kind and subject, and gives the change
     * when the points moved: none once the daily cap is reached, or when serial voting annulled it.
     *
     * @throws SelfRecognitionRefused when the peer is the member
     */
    public function recognize(string $kind, string $by, string $member, string $subject): ?ReputationChange
    {
        $recognition = $this->rules->kind($kind);
        [$by, $member, $subject] = $this->peers($by, $member, $subject);
        $id = $this->id('r', $kind, $by, $member, $subject);

        if ($this->store->find($id) instanceof Entry) {
            return null;
        }

        $now = $this->clock->now();
        $day = $this->dayOf($now);
        $before = $this->pointsFrom($member);
        $earlier = $this->store->recognitionsBetween($by, $member, $day);
        $annulled = \count($earlier) + 1 >= $this->rules->serialThreshold;
        $this->store->add(new Entry($id, EntryType::Recognition, $member, $recognition->points, $recognition->capped, $by, $now, $day, $annulled, $kind, $subject));

        if ($annulled) {
            $this->annulRun($earlier, $by, $member, $day);
        }

        return $this->changed($member, $before, EntryType::Recognition, $now);
    }

    /**
     * Withdraws a peer's recognition, and with it exactly what it gave. A recognition never given changes nothing.
     */
    public function retract(string $kind, string $by, string $member, string $subject): ?ReputationChange
    {
        [$by, $member, $subject] = $this->peers($by, $member, $subject);
        $before = $this->pointsFrom($member);
        $this->store->remove($this->id('r', $kind, $by, $member, $subject));

        return $this->changed($member, $before, EntryType::Recognition, $this->clock->now());
    }

    /**
     * Corrects the member's reputation by hand, up or down, outside the daily cap and never under the floor; the reason
     * is shown in the member's history.
     *
     * @param ?string $once a key of the form or the message that asks for it: the same correction sent again under the same
     *                      key is recorded once
     *
     * @return ?ReputationChange null when the points did not move, or when it was recorded already
     */
    public function correct(string $member, int $points, string $by, string $reason, ?string $once = null): ?ReputationChange
    {
        $member = Identifier::member($member);
        $by = Identifier::member($by);
        $reason = Identifier::reason($reason);

        if ($by === $member) {
            throw SelfRecognitionRefused::for($member);
        }

        if (0 === $points || abs($points) > ReputationRules::MAX_CORRECTION) {
            throw InvalidReputation::because(\sprintf('A correction is from 1 to %d points, up or down.', ReputationRules::MAX_CORRECTION));
        }

        $id = null === $once ? new Ulid()->toBase32() : $this->id('c', $by, $member, (string) $points, $reason, $once);

        if (null !== $once && $this->store->find($id) instanceof Entry) {
            return null;
        }

        $now = $this->clock->now();
        $before = $this->pointsFrom($member);
        $this->store->add(new Entry($id, EntryType::Correction, $member, $points, false, $by, $now, $this->dayOf($now), reason: $reason));

        return $this->changed($member, $before, EntryType::Correction, $now);
    }

    /**
     * Records that a peer found the member's contribution not helpful: a private signal to the member, once per peer and
     * subject, worth no points.
     *
     * @throws SelfRecognitionRefused when the peer is the member
     */
    public function markNotHelpful(string $by, string $member, string $subject): void
    {
        [$by, $member, $subject] = $this->peers($by, $member, $subject);
        $id = $this->id('n', $by, $member, $subject);

        if ($this->store->find($id) instanceof Entry) {
            return;
        }

        $now = $this->clock->now();
        $this->store->add(new Entry($id, EntryType::NotHelpful, $member, 0, false, $by, $now, $this->dayOf($now), subject: $subject));
    }

    public function withdrawNotHelpful(string $by, string $member, string $subject): void
    {
        [$by, $member, $subject] = $this->peers($by, $member, $subject);
        $this->store->remove($this->id('n', $by, $member, $subject));
    }

    /**
     * How many peers found each of the member's contributions not helpful, for the member's eyes only.
     *
     * @return array<string, int> by subject
     */
    public function notHelpfulOf(string $member): array
    {
        $counts = [];

        foreach ($this->store->entriesOf(Identifier::member($member)) as $entry) {
            if (EntryType::NotHelpful === $entry->type && null !== $entry->subject) {
                $counts[$entry->subject] = ($counts[$entry->subject] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * The member's history, newest first: each recognition and correction with the points it counted. The "not helpful"
     * signals and the peers' identities are left out.
     *
     * @return list<HistoryLine>
     */
    public function historyOf(string $member, int $limit = 50): array
    {
        if ($limit < 1 || $limit > self::MAX_HISTORY) {
            throw InvalidReputation::because(\sprintf('A history gives 1 to %d lines.', self::MAX_HISTORY));
        }

        $entries = $this->store->entriesOf(Identifier::member($member));
        [, , $counted] = $this->fold($entries);
        $lines = [];

        for ($i = \count($entries) - 1; $i >= 0; --$i) {
            $entry = $entries[$i];

            if (EntryType::NotHelpful === $entry->type) {
                continue;
            }

            $lines[] = new HistoryLine($entry->type, $entry->points, $counted[$i], $entry->at, $entry->annulled, $entry->kind, $entry->subject, $entry->reason);

            if (\count($lines) === $limit) {
                break;
            }
        }

        return $lines;
    }

    /**
     * Forgets everything a peer gave — recognitions and "not helpful" —, when their account is erased, and gives the
     * changes of the members whose points moved.
     *
     * @return list<ReputationChange>
     */
    public function forgetVoter(string $by): array
    {
        $by = Identifier::member($by);
        $before = [];

        foreach ($this->store->membersRecognizedBy($by) as $member) {
            $before[] = [$member, $this->pointsFrom($member)];
        }

        $this->store->forgetBy($by);
        $now = $this->clock->now();
        $changes = [];

        foreach ($before as [$member, $points]) {
            $change = $this->changed($member, $points, EntryType::Recognition, $now);

            if ($change instanceof ReputationChange) {
                $changes[] = $change;
            }
        }

        return $changes;
    }

    /**
     * Forgets the member's whole ledger, when their account is erased.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forgetMember(Identifier::member($member));
    }

    /**
     * @param list<Entry> $earlier the peer's other recognitions of the member that day
     */
    private function annulRun(array $earlier, string $by, string $member, string $day): void
    {
        $reversed = 0;

        foreach ($earlier as $entry) {
            if (!$entry->annulled) {
                $this->store->add($entry->annul());
                ++$reversed;
            }
        }

        if ($reversed > 0) {
            $this->events?->dispatch(new SerialVotingDetected($by, $member, $day, $reversed + 1));
        }
    }

    private function changed(string $member, int $before, EntryType $cause, DateTimeImmutable $at): ?ReputationChange
    {
        $after = $this->pointsFrom($member);

        if ($after === $before) {
            return null;
        }

        $change = new ReputationChange($member, $before, $after, $cause, $at);
        $this->events?->dispatch(new ReputationChanged($change));

        return $change;
    }

    private function pointsFrom(string $member): int
    {
        return $this->fold($this->store->entriesOf($member))[0];
    }

    /**
     * Reads the ledger day after day: each day adds its capped points up to the cap, then its other points, and the
     * total never falls under the floor. One pass, bounded by the member's entries.
     *
     * @param list<Entry> $entries in the order they were recorded
     *
     * @return array{int, int, list<int>} the points, the capped points counted today, and the points each entry counted, in order
     */
    private function fold(array $entries): array
    {
        $floor = $this->rules->floor;
        $cap = $this->rules->dailyCap;
        $points = $this->rules->startingPoints;
        $today = $this->dayOf($this->clock->now());
        $day = null;
        $used = 0;
        $delta = 0;
        $counted = [];

        foreach ($entries as $entry) {
            if ($entry->day !== $day) {
                $points = max($floor, $points + $delta);
                $day = $entry->day;
                $used = 0;
                $delta = 0;
            }

            $count = 0;

            if (!$entry->annulled && EntryType::NotHelpful !== $entry->type) {
                if ($entry->capped) {
                    $count = min($entry->points, $cap - $used);
                    $used += $count;
                } else {
                    $count = $entry->points;
                }

                $delta += $count;
            }

            $counted[] = $count;
        }

        return [max($floor, $points + $delta), $day === $today ? $used : 0, $counted];
    }

    /**
     * @return array{string, string, string}
     */
    private function peers(string $by, string $member, string $subject): array
    {
        $by = Identifier::member($by);
        $member = Identifier::member($member);

        if ($by === $member) {
            throw SelfRecognitionRefused::for($member);
        }

        return [$by, $member, Identifier::subject($subject)];
    }

    private function dayOf(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone($this->rules->timezone)->format('Y-m-d');
    }

    private function id(string ...$parts): string
    {
        return hash('sha256', implode("\0", $parts));
    }
}
