<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\Rules\Rule;
use Phil\StoryGraph\Exception\InvalidStory;

/**
 * A way out of a node, towards another node of the story.
 *
 * A choice may hold a condition, a rule of `phil/rules` read against the facts of the reading; a choice whose
 * condition fails is locked, and either hidden or shown as locked. A choice may be taken once per reading, or as
 * often as the reader comes back. A fallback choice is open only when no other choice of its node is, so that a node
 * whose choices are all locked or used still leads somewhere. Its effects are applied when it is taken, before those
 * of the node it leads to.
 */
final readonly class Choice
{
    /**
     * @param list<Effect> $effects
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $target,
        public ?Rule $condition = null,
        public bool $once = false,
        public WhenLocked $whenLocked = WhenLocked::Hide,
        public bool $fallback = false,
        public array $effects = [],
    ) {
        if (!Names::isSymbol($id)) {
            throw InvalidStory::because(\sprintf('"%s" is not a choice identifier', $id));
        }

        if (!Names::isLine($label)) {
            throw InvalidStory::because(\sprintf('the label of the choice "%s" is empty, longer than %d bytes or not one line of text', $id, Names::TEXT_BYTES));
        }

        if (!Names::isNode($target)) {
            throw InvalidStory::because(\sprintf('the choice "%s" leads to "%s", which is not a node identifier', $id, $target));
        }
    }
}
