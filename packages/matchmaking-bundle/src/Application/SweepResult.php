<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Application;

final readonly class SweepResult
{
    public function __construct(
        public int $expired,
        public int $reminded,
        public int $lapsed = 0,
    ) {
    }
}
