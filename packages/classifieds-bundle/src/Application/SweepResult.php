<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

final readonly class SweepResult
{
    public function __construct(
        public int $expired,
        public int $reminded,
    ) {
    }
}
