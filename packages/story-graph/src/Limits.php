<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\StoryGraph\Exception\InvalidLimit;

/**
 * The bounds of a story and of a reading, so that a story written by anyone, or a stored reading changed by hand,
 * costs a known amount of memory and time. Each bound is checked when a story or a reading is built or read, and a
 * typed exception is thrown past it.
 */
final readonly class Limits
{
    /**
     * @param int $maxBytes     the bytes of a JSON or Twee source read
     * @param int $maxNodes     the nodes of a story
     * @param int $maxChoices   the choices of one node
     * @param int $maxEffects   the effects of one node or of one choice
     * @param int $maxVariables the variables a story declares
     * @param int $maxBodyBytes the bytes of the body of one node
     * @param int $maxTags      the tags of one node
     * @param int $maxHistory   the steps a reading keeps, the oldest dropped first; 0 keeps none
     */
    public function __construct(
        public int $maxBytes = 8_388_608,
        public int $maxNodes = 10_000,
        public int $maxChoices = 64,
        public int $maxEffects = 32,
        public int $maxVariables = 256,
        public int $maxBodyBytes = 65_536,
        public int $maxTags = 32,
        public int $maxHistory = 500,
    ) {
        $this->check('maxBytes', $maxBytes, 1_024, 67_108_864);
        $this->check('maxNodes', $maxNodes, 1, 100_000);
        $this->check('maxChoices', $maxChoices, 1, 1_024);
        $this->check('maxEffects', $maxEffects, 1, 1_024);
        $this->check('maxVariables', $maxVariables, 1, 4_096);
        $this->check('maxBodyBytes', $maxBodyBytes, 1, 1_048_576);
        $this->check('maxTags', $maxTags, 1, 256);
        $this->check('maxHistory', $maxHistory, 0, 100_000);
    }

    private function check(string $name, int $value, int $minimum, int $maximum): void
    {
        if ($value < $minimum || $value > $maximum) {
            throw InvalidLimit::outOfRange($name, $value, $minimum, $maximum);
        }
    }
}
