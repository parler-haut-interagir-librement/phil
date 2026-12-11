<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

/**
 * A single choice that asks to show more choices than it has: each attempt shows all of them, fewer than asked.
 */
final readonly class DrawShortfall
{
    public function __construct(
        public int $available,
        public int $requested,
    ) {
    }
}
