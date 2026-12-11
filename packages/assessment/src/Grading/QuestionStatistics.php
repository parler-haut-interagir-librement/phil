<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Score\Decimal;

/**
 * What the marked attempts say of one version of a question: how many answered it, its facility — the mean share of
 * its highest mark earned, from 0 to 1 — and its discrimination — the facility among the best attempts minus the
 * facility among the weakest, from -1 to 1 —, unknown below four attempts.
 */
final readonly class QuestionStatistics
{
    public function __construct(
        public string $question,
        public int $version,
        public int $attempts,
        public Decimal $facility,
        public ?Decimal $discrimination,
    ) {
    }

    /**
     * Whether the question tells the stronger from the weaker too little to be kept as it is: a discrimination below
     * the threshold, 0.2 unless the application chooses another. Unknown is not poor.
     */
    public function distinguishesPoorly(?Decimal $threshold = null): bool
    {
        return $this->discrimination instanceof Decimal && $this->discrimination->isLessThan($threshold ?? Decimal::of('0.2'));
    }
}
