<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidReading;

/**
 * Where one reader stands in one story: the current node, the variables, how many times each node was entered, the
 * once-only choices already taken, the number of choices taken and the latest steps.
 *
 * A reading is a value: `Navigator` gives a new one at each choice and never changes one in place, so that a reading
 * is stored, compared or replayed freely. It names the story and the revision it was read on; it holds no identifier
 * of a person, which the application keeps beside it.
 */
final readonly class Reading
{
    /** @var array<string, bool|int|string> */
    public array $variables;

    /** @var array<array-key, int> */
    private array $visits;

    /** @var array<array-key, list<string>> */
    private array $used;

    /**
     * @param array<array-key, bool|int|string> $variables a variable name is a text, though PHP keys `"7"` as an integer
     * @param array<array-key, int>             $visits    the times each node was entered, by node identifier
     * @param array<array-key, list<string>>    $used      the once-only choices taken, by node identifier
     * @param list<Step>                        $history   the latest steps, the oldest first
     */
    public function __construct(
        public string $storyId,
        public string $revision,
        public string $node,
        array $variables = [],
        array $visits = [],
        array $used = [],
        public int $turns = 0,
        public array $history = [],
    ) {
        if (!Names::isStory($storyId) || !Names::isRevision($revision) || !Names::isNode($node)) {
            throw InvalidReading::because('the story, its revision or the current node is not an identifier');
        }

        if ($turns < 0 || $turns > Names::INTEGER_BOUND) {
            throw InvalidReading::because('the number of choices taken is out of bounds');
        }

        $declared = [];

        foreach ($variables as $key => $value) {
            $name = (string) $key;

            if (!Names::isSymbol($name) || !Names::isValue($value)) {
                throw InvalidReading::because(\sprintf('the variable "%s" has no valid name or value', $name));
            }

            $declared[$name] = $value;
        }

        foreach ($visits as $visited => $count) {
            if (!Names::isNode((string) $visited) || $count < 1 || $count > Names::INTEGER_BOUND) {
                throw InvalidReading::because(\sprintf('the visits of "%s" are not a positive count of a node', $visited));
            }
        }

        foreach ($used as $at => $choices) {
            if (!Names::isNode((string) $at) || [] === $choices || \count($choices) !== \count(array_unique($choices))) {
                throw InvalidReading::because(\sprintf('the choices taken at "%s" are not a list of distinct choices', $at));
            }

            foreach ($choices as $choice) {
                if (!Names::isSymbol($choice)) {
                    throw InvalidReading::because(\sprintf('a choice taken at "%s" is not a choice identifier', $at));
                }
            }
        }

        $this->variables = $declared;
        $this->visits = $visits;
        $this->used = $used;
    }

    /**
     * The reading after one step, built by `Navigator` from a story that was checked whole: the node, the variables
     * and the visits it gives come from that story, so only what the step adds is checked, not the whole state again.
     *
     * @internal
     *
     * @param array<string, bool|int|string> $variables
     * @param array<array-key, int>          $visits
     * @param array<array-key, list<string>> $used
     * @param list<Step>                     $history
     */
    public function advanced(string $node, array $variables, array $visits, array $used, int $turns, array $history): self
    {
        \assert(Names::isNode($node) && $turns >= $this->turns && $turns <= Names::INTEGER_BOUND);

        return clone($this, [
            'node' => $node,
            'variables' => $variables,
            'visits' => $visits,
            'used' => $used,
            'turns' => $turns,
            'history' => $history,
        ]);
    }

    public function variable(string $name): bool|int|string|null
    {
        return $this->variables[$name] ?? null;
    }

    public function visitsOf(string $node): int
    {
        return $this->visits[$node] ?? 0;
    }

    /**
     * The nodes entered at least once, in the order they were first entered.
     *
     * @return list<string>
     */
    public function visitedNodes(): array
    {
        return array_map(strval(...), array_keys($this->visits));
    }

    /**
     * @return array<array-key, int>
     */
    public function visits(): array
    {
        return $this->visits;
    }

    public function hasUsed(string $node, string $choice): bool
    {
        return \in_array($choice, $this->used[$node] ?? [], true);
    }

    /**
     * The once-only choices taken, by node identifier.
     *
     * @return array<array-key, list<string>>
     */
    public function used(): array
    {
        return $this->used;
    }
}
