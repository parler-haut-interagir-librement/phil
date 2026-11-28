<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Exception\NoValidDraw;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * Draws who gives to whom.
 *
 * The participants are sorted in byte order first, so the order they are given in never changes the result: with the
 * same randomizer state — a `DrawSeed` — the same participants and rules give the same draw.
 *
 * A participant left without a possible receiver or giver is named first. A single loop is then drawn by shuffling
 * the participants and linking each to the next; the first shuffle that breaks no rule wins, so the loop is uniform
 * among the allowed single loops. When `shuffleAttempts` shuffles all break a rule, a matching gives a complete draw —
 * or proves that none exists — and its loops are joined two by two, within `searchBudget` pairs looked at. Any complete
 * draw is drawn the same way, from shuffled permutations, then by the matching. The draws that the matching gives are
 * all possible, but not equally likely.
 *
 * The drawer keeps no state between two calls: one instance serves every request of a long-running worker.
 */
final readonly class Drawer
{
    public const int SHUFFLE_ATTEMPTS = 200;

    public const int SEARCH_BUDGET = 2_000_000;

    public function __construct(
        private int $shuffleAttempts = self::SHUFFLE_ATTEMPTS,
        private int $searchBudget = self::SEARCH_BUDGET,
    ) {
        if ($shuffleAttempts < 1 || $shuffleAttempts > 100_000) {
            throw InvalidInput::because('A drawer tries from 1 to 100,000 shuffles.');
        }

        if ($searchBudget < 1 || $searchBudget > 100_000_000) {
            throw InvalidInput::because('A drawer looks at 1 to 100,000,000 pairs to join loops.');
        }
    }

    /**
     * @param array<array-key, string> $participants 2 to `Draw::MAX_PARTICIPANTS` distinct identifiers
     * @param Randomizer|null          $randomizer   the system's secure source when null
     */
    public function draw(
        array $participants,
        ?Constraints $constraints = null,
        CyclePolicy $policy = CyclePolicy::PreferSingleCycle,
        ?Randomizer $randomizer = null,
    ): Draw {
        $ids = Identifier::checkList($participants, 2, Draw::MAX_PARTICIPANTS);
        $constraints ??= Constraints::none();
        $randomizer ??= new Randomizer(new Secure());
        $n = \count($ids);

        $everyone = array_fill(0, $n, true);
        $incoming = array_fill(0, $n, 0);

        /** @var list<array<int, true>> $allowed giver index => receiver indexes */
        $allowed = [];

        foreach ($constraints->blockedAmong($ids) as $i => $blocked) {
            $row = array_diff_key($everyone, $blocked);

            if ([] === $row) {
                throw NoValidDraw::nobodyToGiveTo($ids[$i]);
            }

            foreach ($row as $j => $_) {
                ++$incoming[$j];
            }

            $allowed[] = $row;
        }

        foreach ($incoming as $j => $count) {
            if (0 === $count) {
                throw NoValidDraw::nobodyToReceiveFrom($ids[$j]);
            }
        }

        $receivers = CyclePolicy::AnyCycles === $policy
            ? $this->anyDraw($allowed, $n, $randomizer)
            : $this->singleLoop($allowed, $n, $randomizer, CyclePolicy::SingleCycle === $policy);
        $map = [];

        foreach ($receivers as $giver => $receiver) {
            $map[$ids[$giver]] = $ids[$receiver];
        }

        return new Draw($map);
    }

    /**
     * Draws from a seed whose commitment was published beforehand; anyone holding the revealed seed, the participants
     * and the rules draws the same again.
     *
     * @param array<array-key, string> $participants
     */
    public function drawWithSeed(
        array $participants,
        DrawSeed $seed,
        ?Constraints $constraints = null,
        CyclePolicy $policy = CyclePolicy::PreferSingleCycle,
    ): Draw {
        return $this->draw($participants, $constraints, $policy, new Randomizer($seed->engine()));
    }

    /**
     * @param list<array<int, true>> $allowed
     *
     * @return list<int> giver index => receiver index: a single loop, or as few loops as were joined when none is required
     */
    private function singleLoop(array $allowed, int $n, Randomizer $randomizer, bool $required): array
    {
        $indexes = range(0, $n - 1);

        for ($attempt = 0; $attempt < $this->shuffleAttempts; ++$attempt) {
            $order = $randomizer->shuffleArray($indexes);

            if ($this->isLoop($order, $allowed, $n)) {
                return $this->loopToReceivers($order, $n);
            }
        }

        [$receivers, $single] = $this->merged($this->matching($allowed, $n, $randomizer), $allowed, $n, $randomizer);

        if (!$single && $required) {
            throw NoValidDraw::searchExhausted();
        }

        return $receivers;
    }

    /**
     * @param list<int>              $order
     * @param list<array<int, true>> $allowed
     */
    private function isLoop(array $order, array $allowed, int $n): bool
    {
        for ($k = 0; $k < $n; ++$k) {
            if (!isset($allowed[$order[$k]][$order[($k + 1) % $n]])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<int> $order
     *
     * @return list<int>
     */
    private function loopToReceivers(array $order, int $n): array
    {
        $position = array_flip($order);

        return array_map(static fn (int $giver): int => $order[($position[$giver] + 1) % $n], range(0, $n - 1));
    }

    /**
     * Merges the loops of a complete draw into one: when a giver of one loop and a giver of another may take each
     * other's receiver, swapping them joins the two loops. Givers are tried in a shuffled order, within `searchBudget`
     * pairs looked at.
     *
     * @param list<int>              $receivers
     * @param list<array<int, true>> $allowed
     *
     * @return array{list<int>, bool} the draw with its loops joined as far as they could be, and whether one is left
     */
    private function merged(array $receivers, array $allowed, int $n, Randomizer $randomizer): array
    {
        $loop = $this->loopLabels($receivers, $n);
        $loops = \count(array_unique($loop));
        $budget = $this->searchBudget;
        $order = $randomizer->shuffleArray(range(0, $n - 1));

        while ($loops > 1) {
            $swap = $this->joiningSwap($receivers, $loop, $allowed, $order, $budget);

            if (null === $swap) {
                return [array_values($receivers), false];
            }

            [$a, $c] = $swap;
            $receiverOfA = $receivers[$a];
            $receivers[$a] = $receivers[$c];
            $receivers[$c] = $receiverOfA;
            $from = $loop[$c];

            foreach ($loop as $node => $label) {
                if ($label === $from) {
                    $loop[$node] = $loop[$a];
                }
            }

            --$loops;
        }

        return [array_values($receivers), true];
    }

    /**
     * @param list<int> $receivers
     *
     * @return list<int> each participant's loop, named by its first participant
     */
    private function loopLabels(array $receivers, int $n): array
    {
        $loop = array_fill(0, $n, -1);

        for ($start = 0; $start < $n; ++$start) {
            for ($node = $start; $loop[$node] < 0; $node = $receivers[$node]) {
                $loop[$node] = $start;
            }
        }

        return $loop;
    }

    /**
     * @param array<int, int>        $receivers
     * @param array<int, int>        $loop
     * @param list<array<int, true>> $allowed
     * @param list<int>              $order
     *
     * @return array{int, int}|null two givers of different loops that may swap their receivers, or null when none may
     *                              or the budget ran out
     */
    private function joiningSwap(array $receivers, array $loop, array $allowed, array $order, int &$budget): ?array
    {
        foreach ($order as $a) {
            foreach ($order as $c) {
                if ($loop[$a] === $loop[$c]) {
                    continue;
                }

                if (--$budget < 0) {
                    return null;
                }

                if (isset($allowed[$a][$receivers[$c]], $allowed[$c][$receivers[$a]])) {
                    return [$a, $c];
                }
            }
        }

        return null;
    }

    /**
     * @param list<array<int, true>> $allowed
     *
     * @return list<int> giver index => receiver index
     */
    private function anyDraw(array $allowed, int $n, Randomizer $randomizer): array
    {
        $indexes = range(0, $n - 1);

        for ($attempt = 0; $attempt < $this->shuffleAttempts; ++$attempt) {
            $receivers = $randomizer->shuffleArray($indexes);

            if ($this->isDraw($receivers, $allowed, $n)) {
                return $receivers;
            }
        }

        return $this->matching($allowed, $n, $randomizer);
    }

    /**
     * @param list<int>              $receivers
     * @param list<array<int, true>> $allowed
     */
    private function isDraw(array $receivers, array $allowed, int $n): bool
    {
        for ($giver = 0; $giver < $n; ++$giver) {
            if (!isset($allowed[$giver][$receivers[$giver]])) {
                return false;
            }
        }

        return true;
    }

    /**
     * A perfect matching of givers to receivers by augmenting paths, givers and their receivers taken in a shuffled
     * order; a giver that no augmenting path reaches proves that no complete draw exists.
     *
     * @param list<array<int, true>> $allowed
     *
     * @return list<int> giver index => receiver index
     */
    private function matching(array $allowed, int $n, Randomizer $randomizer): array
    {
        /** @var list<list<int>> $next */
        $next = [];

        foreach ($allowed as $row) {
            $next[] = $randomizer->shuffleArray(array_keys($row));
        }

        $receiverOf = array_fill(0, $n, -1);
        $giverOf = array_fill(0, $n, -1);

        foreach ($randomizer->shuffleArray(range(0, $n - 1)) as $start) {
            $reachedFrom = [];
            $queue = [$start];
            $found = -1;

            for ($head = 0; $head < \count($queue) && $found < 0; ++$head) {
                foreach ($next[$queue[$head]] as $receiver) {
                    if (isset($reachedFrom[$receiver])) {
                        continue;
                    }

                    $reachedFrom[$receiver] = $queue[$head];

                    if ($giverOf[$receiver] < 0) {
                        $found = $receiver;

                        break;
                    }

                    $queue[] = $giverOf[$receiver];
                }
            }

            if ($found < 0) {
                throw NoValidDraw::noDraw();
            }

            for ($receiver = $found; $receiver >= 0;) {
                $giver = $reachedFrom[$receiver];
                $previous = $receiverOf[$giver];
                $receiverOf[$giver] = $receiver;
                $giverOf[$receiver] = $giver;
                $receiver = $previous;
            }
        }

        return array_values($receiverOf);
    }
}
