<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

/**
 * One gift of a draw: the giver and the person they give to.
 */
final readonly class Pair
{
    public function __construct(
        public string $giver,
        public string $receiver,
    ) {
    }
}
