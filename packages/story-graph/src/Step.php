<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidReading;

/**
 * One choice taken during a reading: the node left, the choice, and the node entered.
 */
final readonly class Step
{
    public function __construct(
        public string $from,
        public string $choice,
        public string $to,
    ) {
        if (!Names::isNode($from) || !Names::isNode($to) || !Names::isSymbol($choice)) {
            throw InvalidReading::because('a step names a node or a choice that is not an identifier');
        }
    }
}
