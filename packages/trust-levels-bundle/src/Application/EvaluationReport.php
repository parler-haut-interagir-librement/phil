<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application;

/**
 * What a run over the members did: how many it evaluated, how many changed level, and how many it skipped because
 * the activity source gave an identifier or an activity the library refuses.
 */
final readonly class EvaluationReport
{
    public function __construct(
        public int $evaluated = 0,
        public int $changed = 0,
        public int $skipped = 0,
    ) {
    }
}
