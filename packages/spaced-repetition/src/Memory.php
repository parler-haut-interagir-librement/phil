<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

/**
 * The memory model of a card: its stability, the number of days after which recall falls to 90 %, and its difficulty,
 * from 1 to 10.
 */
final readonly class Memory
{
    public function __construct(
        public float $stability,
        public float $difficulty,
    ) {
    }
}
