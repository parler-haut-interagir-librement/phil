<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\Rules\Exception\MissingFact;
use Phil\Rules\Fact\FactSource;

/**
 * The facts a condition of a choice reads: those of the reading, then those the application adds.
 *
 * - `var.<name>`: the value of a variable the story declares;
 * - `visits.<node>`: how many times the reader entered a node of the story, 0 when never;
 * - `story.node`: the identifier of the current node;
 * - `story.turns`: the number of choices taken.
 *
 * Any other name is asked of the application's facts, such as the score of a quiz or the date of enrolment; the
 * prefixes `var.`, `visits.` and `story.` are never asked of them, so that the application cannot shadow the reading.
 */
final readonly class ReadingFacts implements FactSource
{
    public function __construct(
        private Story $story,
        private Reading $reading,
        private ?FactSource $application = null,
    ) {
    }

    public function has(string $name): bool
    {
        if (str_starts_with($name, 'var.')) {
            return \array_key_exists(substr($name, 4), $this->reading->variables);
        }

        if (str_starts_with($name, 'visits.')) {
            return $this->story->has(substr($name, 7));
        }

        if (str_starts_with($name, 'story.')) {
            return 'story.node' === $name || 'story.turns' === $name;
        }

        return $this->application instanceof FactSource && $this->application->has($name);
    }

    public function get(string $name): mixed
    {
        if (!$this->has($name)) {
            throw MissingFact::named($name);
        }

        return match (true) {
            str_starts_with($name, 'var.') => $this->reading->variables[substr($name, 4)],
            str_starts_with($name, 'visits.') => $this->reading->visitsOf(substr($name, 7)),
            'story.node' === $name => $this->reading->node,
            'story.turns' === $name => $this->reading->turns,
            default => $this->application?->get($name),
        };
    }
}
