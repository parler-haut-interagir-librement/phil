<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Check;

use Phil\Rules\Condition\All;
use Phil\Rules\Condition\Any;
use Phil\Rules\Condition\Condition;
use Phil\Rules\Condition\Leaf;
use Phil\Rules\Condition\Not;
use Phil\Rules\Rule;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Story;

/**
 * Checks the shape of a story before it is published: dead ends, nodes never reached, traps with no way to an ending,
 * passages whose choices may all be closed, conditions that read what the story does not hold, and loops.
 *
 * The graph is read as if every condition could pass: a node is reachable when some path of choices leads to it. The
 * check runs in time linear in the nodes and choices, without recursion, so the largest story the limits allow is
 * checked in one call.
 */
final readonly class GraphChecker
{
    public function check(Story $story): Report
    {
        $ids = [];
        $index = [];

        foreach ($story->nodes as $position => $node) {
            $ids[$position] = $node->id;
            $index[$node->id] = $position;
        }

        $count = \count($ids);
        /** @var array<int, list<int>> $successors */
        $successors = array_fill(0, $count, []);
        /** @var array<int, list<int>> $predecessors */
        $predecessors = array_fill(0, $count, []);
        $endings = [];

        foreach ($story->nodes as $position => $node) {
            if ($node->isEnding()) {
                $endings[] = $position;
            }

            foreach ($node->choices as $choice) {
                $target = $index[$choice->target];
                $successors[$position][] = $target;
                $predecessors[$target][] = $position;
            }
        }

        $reachable = $this->walk([$index[$story->start]], $successors, $count);
        $leadsToEnd = $this->walk($endings, $predecessors, $count);
        $findings = [];

        if ([] === $endings) {
            $findings[] = new Finding(FindingKind::NoEnding);
        }

        foreach ($story->nodes as $position => $node) {
            if (!$node->isEnding() && [] === $node->choices) {
                $findings[] = new Finding(FindingKind::DeadEnd, [$node->id]);
            } elseif ($reachable[$position] && [] !== $endings && !$leadsToEnd[$position]) {
                $findings[] = new Finding(FindingKind::Trap, [$node->id]);
            }

            if (!$reachable[$position]) {
                $findings[] = new Finding(FindingKind::Unreachable, [$node->id]);
            }

            if ([] !== $node->choices && [] === array_filter($node->choices, static fn (Choice $choice): bool => !$choice->condition instanceof Rule && !$choice->once)) {
                $findings[] = new Finding(FindingKind::MayStall, [$node->id]);
            }

            foreach ($node->choices as $choice) {
                if ($choice->condition instanceof Rule) {
                    $this->facts($choice->condition->condition, $story, $node->id, $choice->id, $findings);
                }
            }
        }

        foreach ($this->cycles($successors, $count) as $cycle) {
            $findings[] = new Finding(FindingKind::Cycle, array_map(static fn (int $position): string => $ids[$position], $cycle));
        }

        return new Report($findings);
    }

    /**
     * The nodes reached from the given ones along the edges.
     *
     * @param list<int>             $from
     * @param array<int, list<int>> $edges
     *
     * @return array<int, bool>
     */
    private function walk(array $from, array $edges, int $count): array
    {
        $seen = array_fill(0, $count, false);
        $queue = $from;

        foreach ($from as $position) {
            $seen[$position] = true;
        }

        while ([] !== $queue) {
            $position = array_pop($queue);

            foreach ($edges[$position] as $next) {
                if (!$seen[$next]) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return $seen;
    }

    /**
     * @param list<Finding> $findings
     */
    private function facts(Condition $condition, Story $story, string $node, string $choice, array &$findings): void
    {
        $pending = [$condition];

        while ([] !== $pending) {
            $current = array_pop($pending);

            if ($current instanceof All || $current instanceof Any) {
                array_push($pending, ...array_reverse($current->conditions));

                continue;
            }

            if ($current instanceof Not) {
                $pending[] = $current->condition;

                continue;
            }

            if (!$current instanceof Leaf || !\is_string($fact = $current->operands['fact'] ?? null)) {
                continue;
            }

            if (str_starts_with($fact, 'var.') && !\array_key_exists(substr($fact, 4), $story->variables)) {
                $findings[] = new Finding(FindingKind::UnknownVariable, [$node], $choice, substr($fact, 4));
            } elseif (str_starts_with($fact, 'visits.') && !$story->has(substr($fact, 7))) {
                $findings[] = new Finding(FindingKind::UnknownNode, [$node], $choice, substr($fact, 7));
            }
        }
    }

    /**
     * The strongly connected components that hold a loop — two nodes or more, or one node leading to itself —, each
     * in the order of the story, found by Tarjan's algorithm with an explicit stack.
     *
     * @param array<int, list<int>> $successors
     *
     * @return list<list<int>>
     */
    private function cycles(array $successors, int $count): array
    {
        $order = array_fill(0, $count, -1);
        // A node's low link and its place on the stack are set when the walk enters it, before either is read.
        /** @var array<int, int> $low */
        $low = [];
        /** @var array<int, bool> $onStack */
        $onStack = [];
        $stack = [];
        $counter = 0;
        $cycles = [];

        for ($root = 0; $root < $count; ++$root) {
            if (-1 !== $order[$root]) {
                continue;
            }

            /** @var list<array{int, int}> $frames the node and the index of its next successor */
            $frames = [[$root, 0]];
            $order[$root] = $low[$root] = $counter++;
            $stack[] = $root;
            $onStack[$root] = true;

            while ([] !== $frames) {
                $top = \count($frames) - 1;
                [$node, $next] = $frames[$top];

                if ($next < \count($successors[$node])) {
                    $frames[$top][1] = $next + 1;
                    $successor = $successors[$node][$next];

                    if (-1 === $order[$successor]) {
                        $order[$successor] = $low[$successor] = $counter++;
                        $stack[] = $successor;
                        $onStack[$successor] = true;
                        $frames[] = [$successor, 0];
                    } elseif ($onStack[$successor]) {
                        $low[$node] = min($low[$node], $order[$successor]);
                    }

                    continue;
                }

                array_pop($frames);

                if ([] !== $frames) {
                    $parent = $frames[\count($frames) - 1][0];
                    $low[$parent] = min($low[$parent], $low[$node]);
                }

                if ($low[$node] !== $order[$node]) {
                    continue;
                }

                $component = $this->component($stack, $onStack, $node);

                if (\count($component) > 1 || \in_array($node, $successors[$node], true)) {
                    $cycles[] = $component;
                }
            }
        }

        usort($cycles, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $cycles;
    }

    /**
     * Pops the strongly connected component whose root is `$node` off the stack, sorted in the order of the story.
     *
     * @param list<int>        $stack
     * @param array<int, bool> $onStack
     *
     * @return non-empty-list<int>
     */
    private function component(array &$stack, array &$onStack, int $node): array
    {
        $component = [];

        do {
            $member = array_pop($stack);
            \assert(\is_int($member));
            $onStack[$member] = false;
            $component[] = $member;
        } while ($member !== $node);

        sort($component);

        return $component;
    }
}
