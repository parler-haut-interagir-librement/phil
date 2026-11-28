<?php

declare(strict_types=1);

namespace Phil\PeerReview\Calibration;

/**
 * Where a reviewer stands in the calibration: the examples agreed, those still open, those whose attempts ran out.
 */
final readonly class CalibrationStatus
{
    /**
     * @param list<string> $agreed    the examples on which the reviewer came within the tolerance
     * @param list<string> $exhausted the examples on which every attempt failed
     * @param list<string> $open      the examples with attempts left and no agreement yet
     */
    public function __construct(
        public array $agreed,
        public array $exhausted,
        public array $open,
    ) {
    }

    /**
     * The status of a reviewer from their attempts, in the order of the policy's examples.
     *
     * @param list<CalibrationAttempt> $attempts the reviewer's attempts on the activity
     */
    public static function of(CalibrationPolicy $policy, array $attempts): self
    {
        $agreed = [];
        $exhausted = [];
        $open = [];

        foreach ($policy->examples as $example) {
            $tries = array_filter($attempts, static fn (CalibrationAttempt $attempt): bool => $attempt->example === $example->id);

            if (array_any($tries, static fn (CalibrationAttempt $attempt): bool => $attempt->agreed)) {
                $agreed[] = $example->id;
            } elseif (\count($tries) >= $policy->maxAttempts) {
                $exhausted[] = $example->id;
            } else {
                $open[] = $example->id;
            }
        }

        return new self($agreed, $exhausted, $open);
    }

    /**
     * Every example is agreed or out of attempts: the reviewer may assess peers.
     */
    public function isComplete(): bool
    {
        return [] === $this->open;
    }

    /**
     * Every example is agreed.
     */
    public function agreedOnAll(): bool
    {
        return [] === $this->open && [] === $this->exhausted;
    }

    /**
     * Whether the example is settled for the reviewer, agreed or out of attempts: its reference may be shown.
     */
    public function hasSettled(string $example): bool
    {
        return \in_array($example, $this->agreed, true) || \in_array($example, $this->exhausted, true);
    }
}
