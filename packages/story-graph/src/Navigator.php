<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\Rules\Evaluation\Result;
use Phil\Rules\Fact\FactSource;
use Phil\StoryGraph\Exception\ChoiceUnavailable;
use Phil\StoryGraph\Exception\InvalidReading;

/**
 * Moves a reading through a story: starts it, lists the choices open where it stands, takes one, and adopts a
 * reading begun on an earlier revision of the story.
 *
 * The navigator holds no state: every call takes the story and the reading and gives a new reading, so one instance
 * serves every reader of a long-running worker. The facts of the application, such as a quiz score, are passed to
 * each call that reads conditions.
 */
final readonly class Navigator
{
    public function start(Story $story): Reading
    {
        $start = $story->startNode();
        $variables = $this->apply($start->effects, $story->variables);

        return new Reading($story->id, $story->revision, $start->id, $variables, [$start->id => 1]);
    }

    public function current(Story $story, Reading $reading): Node
    {
        $this->ensureOf($story, $reading);
        $node = $story->node($reading->node);

        if (!$node instanceof Node) {
            throw InvalidReading::because(\sprintf('the current node "%s" is not in the story', $reading->node));
        }

        return $node;
    }

    public function isFinished(Story $story, Reading $reading): bool
    {
        return $this->current($story, $reading)->isEnding();
    }

    /**
     * The choices the reader sees: open ones, and locked ones whose choice asks to be shown, in the order of the node;
     * once-only choices already taken are left out; fallback choices are listed only when no other choice is open.
     * An ending gives none.
     *
     * @return list<ChoiceOption>
     */
    public function choices(Story $story, Reading $reading, ?FactSource $facts = null): array
    {
        $node = $this->current($story, $reading);
        $scope = new ReadingFacts($story, $reading, $facts);
        $regular = [];
        $fallbacks = [];
        $open = false;

        foreach ($node->choices as $choice) {
            if ($choice->once && $reading->hasUsed($node->id, $choice->id)) {
                continue;
            }

            $result = $choice->condition?->evaluate($scope);
            $passed = !$result instanceof Result || $result->passed;

            if (!$passed && WhenLocked::Hide === $choice->whenLocked) {
                continue;
            }

            $option = new ChoiceOption($choice, $passed, $result);

            if ($choice->fallback) {
                $fallbacks[] = $option;

                continue;
            }

            $regular[] = $option;
            $open = $open || $passed;
        }

        return $open ? $regular : [...$regular, ...$fallbacks];
    }

    /**
     * Takes a choice: applies its effects, enters its target and applies the target's effects.
     *
     * @throws ChoiceUnavailable when the choice is not open where the reading stands
     */
    public function choose(Story $story, Reading $reading, string $choiceId, ?FactSource $facts = null): Reading
    {
        $node = $this->current($story, $reading);

        if ($node->isEnding()) {
            throw ChoiceUnavailable::ended($node->id);
        }

        $choice = $node->choice($choiceId);

        if (!$choice instanceof Choice) {
            throw ChoiceUnavailable::unknown($node->id, $choiceId);
        }

        if ($choice->once && $reading->hasUsed($node->id, $choice->id)) {
            throw ChoiceUnavailable::used($node->id, $choice->id);
        }

        $listed = array_find($this->choices($story, $reading, $facts), static fn (ChoiceOption $option): bool => $option->choice->id === $choice->id);

        if (!$listed instanceof ChoiceOption || !$listed->open) {
            $passes = $choice->condition?->evaluate(new ReadingFacts($story, $reading, $facts))->passed ?? true;

            throw $choice->fallback && $passes ? ChoiceUnavailable::fallback($node->id, $choice->id) : ChoiceUnavailable::locked($node->id, $choice->id);
        }

        return $this->move($story, $reading, $node, $choice);
    }

    /**
     * A reading of an earlier revision of the story, brought to the story as it is: the variables the story no longer
     * declares are dropped, new ones take their initial value, a variable whose kind changed is reset, and the visits
     * and once-only choices of nodes and choices removed are forgotten. A reading of this revision comes back as is.
     *
     * @throws InvalidReading when the reading is of another story, or stands on a node the story no longer holds
     */
    public function adopt(Story $story, Reading $reading): Reading
    {
        if ($reading->storyId !== $story->id) {
            throw InvalidReading::because(\sprintf('the reading is of the story "%s", not "%s"', $reading->storyId, $story->id));
        }

        if ($reading->revision === $story->revision) {
            return $reading;
        }

        if (!$story->has($reading->node)) {
            throw InvalidReading::because(\sprintf('the reading stands on "%s", which the story no longer holds', $reading->node));
        }

        $variables = [];

        foreach ($story->variables as $name => $initial) {
            $variables[$name] = \array_key_exists($name, $reading->variables) && get_debug_type($reading->variables[$name]) === get_debug_type($initial)
                ? $reading->variables[$name]
                : $initial;
        }

        $visits = [];

        foreach ($reading->visits() as $node => $count) {
            if ($story->has((string) $node)) {
                $visits[$node] = $count;
            }
        }

        $used = [];

        foreach ($reading->used() as $node => $choices) {
            $kept = array_values(array_filter(
                $choices,
                static fn (string $choice): bool => true === $story->node((string) $node)?->choice($choice)?->once,
            ));

            if ([] !== $kept) {
                $used[$node] = $kept;
            }
        }

        return new Reading($story->id, $story->revision, $reading->node, $variables, $visits, $used, $reading->turns, $reading->history);
    }

    private function move(Story $story, Reading $reading, Node $from, Choice $choice): Reading
    {
        $target = $story->node($choice->target);
        \assert($target instanceof Node);

        $variables = $this->apply($target->effects, $this->apply($choice->effects, $reading->variables));

        $visits = $reading->visits();
        $visits[$target->id] = min(Names::INTEGER_BOUND, ($visits[$target->id] ?? 0) + 1);

        $used = $reading->used();

        if ($choice->once) {
            $used[$from->id] = [...$used[$from->id] ?? [], $choice->id];
        }

        $history = $reading->history;
        $keep = $story->limits->maxHistory;
        $history[] = new Step($from->id, $choice->id, $target->id);
        $history = \array_slice($history, max(0, \count($history) - $keep));

        return $reading->advanced($target->id, $variables, $visits, $used, min(Names::INTEGER_BOUND, $reading->turns + 1), $history);
    }

    /**
     * @param list<Effect>                   $effects
     * @param array<string, bool|int|string> $variables
     *
     * @return array<string, bool|int|string>
     */
    private function apply(array $effects, array $variables): array
    {
        foreach ($effects as $effect) {
            $variables[$effect->variable] = $effect->applyTo($variables[$effect->variable]);
        }

        return $variables;
    }

    private function ensureOf(Story $story, Reading $reading): void
    {
        if ($reading->storyId !== $story->id || $reading->revision !== $story->revision) {
            throw InvalidReading::because(\sprintf('the reading is of the story "%s" at revision "%s", not "%s" at revision "%s": adopt it first', $reading->storyId, $reading->revision, $story->id, $story->revision));
        }
    }
}
