<?php

declare(strict_types=1);

namespace Phil\PeerReview\Calibration;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;
use Phil\PeerReview\Internal\Utc;
use Phil\ProposalReview\Score;

/**
 * One attempt of a reviewer on an example, with its distance from the reference: the reviewer sees how far they were,
 * and the reference once they agree or run out of attempts.
 */
final readonly class CalibrationAttempt
{
    public string $activity;

    public string $example;

    public string $reviewer;

    public DateTimeImmutable $attemptedAt;

    /**
     * @param list<Score> $scores
     * @param float       $distance from the reference, 0 to 1
     *
     * @throws InvalidInput
     */
    public function __construct(
        string $activity,
        string $example,
        string $reviewer,
        public array $scores,
        public float $distance,
        public bool $agreed,
        DateTimeInterface $attemptedAt,
    ) {
        $this->activity = Identifier::check($activity, 'activity');
        $this->example = Identifier::check($example, 'example');
        $this->reviewer = Identifier::check($reviewer, 'reviewer');

        if ($distance < 0.0 || $distance > 1.0) {
            throw InvalidInput::because('The distance of an attempt from its reference is 0 to 1.');
        }
        $this->attemptedAt = Utc::of($attemptedAt);
    }
}
