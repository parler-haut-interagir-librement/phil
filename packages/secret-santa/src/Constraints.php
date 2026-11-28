<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Phil\SecretSanta\Exception\InvalidInput;

/**
 * Who may not give to whom: a giver kept from one receiver, two people kept from each other, a group — a household, a
 * couple, a team — of which nobody gives to another member, last year's gifts not repeated.
 *
 * The rules are a value: each method gives new rules and leaves these as they are. They name participants by
 * identifier and may name people who are not in a given draw; those rules simply do not apply. Nobody ever gives to
 * themselves, without a rule.
 */
final readonly class Constraints
{
    /** Forbidden pairs and group memberships together. */
    public const int MAX_RULES = 100_000;

    /**
     * @param list<Pair>                         $forbidden  in the order given
     * @param array<string, array<string, true>> $blocked    giver => receivers it may not give to
     * @param list<list<string>>                 $groups     in the order given
     * @param array<string, array<int, true>>    $membership participant => indexes of its groups
     */
    private function __construct(
        private array $forbidden = [],
        private array $blocked = [],
        private array $groups = [],
        private array $membership = [],
        private int $size = 0,
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /**
     * Keeps `$giver` from giving to `$receiver`; the other way stays open.
     */
    public function forbid(string $giver, string $receiver): self
    {
        return $this->forbidAll([new Pair($giver, $receiver)]);
    }

    /**
     * Keeps `$a` and `$b` from giving to each other.
     */
    public function forbidMutual(string $a, string $b): self
    {
        return $this->forbidAll([new Pair($a, $b), new Pair($b, $a)]);
    }

    /**
     * Keeps each giver from giving to the receiver beside it, in one call; a pair already forbidden or of one person
     * adds nothing.
     *
     * @param iterable<Pair> $pairs
     */
    public function forbidAll(iterable $pairs): self
    {
        $forbidden = $this->forbidden;
        $blocked = $this->blocked;
        $size = $this->size;

        foreach ($pairs as $pair) {
            Identifier::check($pair->giver);
            Identifier::check($pair->receiver);

            if ($pair->giver === $pair->receiver || isset($blocked[$pair->giver][$pair->receiver])) {
                continue;
            }

            $this->checkRoom($size, 1);
            $blocked[$pair->giver][$pair->receiver] = true;
            $forbidden[] = $pair;
            ++$size;
        }

        return new self($forbidden, $blocked, $this->groups, $this->membership, $size);
    }

    /**
     * Keeps every member of a group from giving to another member, in one rule: a household, a couple, a team.
     */
    public function keepApart(string ...$members): self
    {
        return $this->keepApartAll([array_values($members)]);
    }

    /**
     * Keeps the members of each group from giving to one another, in one call.
     *
     * @param iterable<array<array-key, string>> $groups each of 2 to `Draw::MAX_PARTICIPANTS` distinct members
     */
    public function keepApartAll(iterable $groups): self
    {
        $all = $this->groups;
        $membership = $this->membership;
        $size = $this->size;

        foreach ($groups as $members) {
            $members = Identifier::checkList($members, 2, Draw::MAX_PARTICIPANTS);
            $this->checkRoom($size, \count($members));
            $index = \count($all);

            foreach ($members as $member) {
                $membership[$member][$index] = true;
            }

            $all[] = $members;
            $size += \count($members);
        }

        return new self($this->forbidden, $this->blocked, $all, $membership, $size);
    }

    /**
     * Keeps every giver of an earlier draw from giving to the same person again.
     */
    public function avoidRepeating(Draw $previous): self
    {
        return $this->forbidAll($previous->pairs());
    }

    /**
     * Whether `$giver` may give to `$receiver`: never to themselves, never against a rule.
     */
    public function allows(string $giver, string $receiver): bool
    {
        if ($giver === $receiver || isset($this->blocked[$giver][$receiver])) {
            return false;
        }

        $mine = $this->membership[$giver] ?? [];
        $theirs = $this->membership[$receiver] ?? [];

        if (\count($theirs) < \count($mine)) {
            [$mine, $theirs] = [$theirs, $mine];
        }

        foreach ($mine as $group => $_) {
            if (isset($theirs[$group])) {
                return false;
            }
        }

        return true;
    }

    /**
     * The receivers each participant may not give to, by position in `$participants`, themselves included: what a
     * draw reads once instead of asking `allows()` for every pair.
     *
     * @param list<string> $participants distinct identifiers
     *
     * @return list<array<int, true>> participant position => positions it may not give to
     *
     * @internal
     */
    public function blockedAmong(array $participants): array
    {
        $position = array_flip($participants);
        $blocked = [];

        foreach ($participants as $i => $participant) {
            $blocked[] = [$i => true];
        }

        foreach ($this->forbidden as $pair) {
            if (isset($position[$pair->giver], $position[$pair->receiver])) {
                $blocked[$position[$pair->giver]][$position[$pair->receiver]] = true;
            }
        }

        foreach ($this->groups as $group) {
            $present = [];

            foreach ($group as $member) {
                if (isset($position[$member])) {
                    $present[$position[$member]] = true;
                }
            }

            foreach ($present as $i => $_) {
                $blocked[$i] += $present;
            }
        }

        return $blocked;
    }

    /**
     * @return list<Pair> the forbidden gifts, in the order given
     */
    public function forbiddenPairs(): array
    {
        return $this->forbidden;
    }

    /**
     * @return list<list<string>> the groups kept apart, each in byte order, in the order given
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * The forbidden pairs and group memberships held, against `MAX_RULES`.
     */
    public function size(): int
    {
        return $this->size;
    }

    private function checkRoom(int $size, int $more): void
    {
        if ($size + $more > self::MAX_RULES) {
            throw InvalidInput::because(\sprintf('A set of rules holds at most %d forbidden pairs and group memberships.', self::MAX_RULES));
        }
    }
}
