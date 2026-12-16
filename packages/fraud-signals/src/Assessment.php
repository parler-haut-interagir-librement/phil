<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * The outcome of one submission: the decision to apply, what the signals found and why, and what full enforcement
 * would have decided. It holds no fact of the submission: it may be logged or kept beside a review.
 */
final readonly class Assessment
{
    /**
     * @param Decision      $decision      the decision to apply
     * @param Decision      $wouldBe       the decision every finding would give, observed ones included
     * @param int           $score         the weights of the counted findings, 100 at most
     * @param int           $observedScore the weights of every finding, observed ones included, 100 at most
     * @param list<Finding> $findings      what the signals found, in the order of the signals
     */
    public function __construct(
        public SubjectKind $kind,
        public Decision $decision,
        public Decision $wouldBe,
        public int $score,
        public int $observedScore,
        public array $findings,
    ) {
    }

    /**
     * Whether observation changed the outcome: the decision applied is milder than what the findings would give.
     */
    public function isObserved(): bool
    {
        return $this->wouldBe !== $this->decision;
    }

    /**
     * The reasons, in English sentences, of the counted findings, then of the observed ones, marked as such.
     *
     * @return list<string>
     */
    public function reasons(): array
    {
        $counted = [];
        $observed = [];

        foreach ($this->findings as $finding) {
            if ($finding->observed) {
                $observed[] = $finding->message.' (observed)';
            } else {
                $counted[] = $finding->message;
            }
        }

        return [...$counted, ...$observed];
    }

    /**
     * The names of the signals that found something, in the order of the signals.
     *
     * @return list<string>
     */
    public function signals(): array
    {
        return array_map(static fn (Finding $finding): string => $finding->signal, $this->findings);
    }
}
