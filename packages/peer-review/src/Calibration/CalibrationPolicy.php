<?php

declare(strict_types=1);

namespace Phil\PeerReview\Calibration;

use Phil\PeerReview\Exception\InvalidInput;

/**
 * The calibration of the reviewers: before assessing their peers, each reviewer assesses every example until their
 * scores come within the tolerance of the reference, or until their attempts run out. Running out of attempts ends the
 * calibration without agreement, so that nobody is stuck: the grades say who agreed.
 */
final readonly class CalibrationPolicy
{
    public const int MAX_EXAMPLES = 20;

    public const int MAX_ATTEMPTS = 10;

    /** @var non-empty-list<Example> */
    public array $examples;

    /**
     * @param list<Example> $examples
     * @param float         $tolerance   the largest distance from the reference that counts as agreeing, from 0 to 1
     * @param int           $maxAttempts the attempts on each example
     * @param bool          $required    whether a reviewer must finish the calibration before assessing a peer
     *
     * @throws InvalidInput
     */
    public function __construct(
        array $examples,
        public float $tolerance = 0.15,
        public int $maxAttempts = 3,
        public bool $required = true,
    ) {
        if ([] === $examples || \count($examples) > self::MAX_EXAMPLES) {
            throw InvalidInput::because(\sprintf('A calibration has 1 to %d examples.', self::MAX_EXAMPLES));
        }

        $ids = array_map(static fn (Example $example): string => $example->id, $examples);

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidInput::because('The examples of a calibration have distinct identifiers.');
        }

        if ($tolerance < 0.0 || $tolerance > 1.0) {
            throw InvalidInput::because('The tolerance of a calibration is 0 to 1.');
        }

        if ($maxAttempts < 1 || $maxAttempts > self::MAX_ATTEMPTS) {
            throw InvalidInput::because(\sprintf('A calibration allows 1 to %d attempts on each example.', self::MAX_ATTEMPTS));
        }

        $this->examples = $examples;
    }

    public function example(string $id): ?Example
    {
        return array_find($this->examples, static fn (Example $example): bool => $example->id === $id);
    }
}
