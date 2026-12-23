<?php

declare(strict_types=1);

namespace Phil\UxCss\Contrast;

/**
 * Two properties that are seen one on the other, and the contrast they must reach in both schemes, in one state of the
 * control.
 */
final readonly class Pair
{
    public function __construct(
        public string $foreground,
        public string $background,
        public float $minimum,
        public State $state = State::Rest,
    ) {
    }
}
