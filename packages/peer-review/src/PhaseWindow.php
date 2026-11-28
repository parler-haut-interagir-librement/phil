<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Utc;

/**
 * One dated phase: from its start, included, to its end, excluded.
 */
final readonly class PhaseWindow
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    /**
     * @throws InvalidInput
     */
    public function __construct(
        public Phase $phase,
        DateTimeInterface $start,
        DateTimeInterface $end,
    ) {
        if (Phase::NotStarted === $phase || Phase::Closed === $phase) {
            throw InvalidInput::because('A schedule dates the submission, calibration, assessment and grading phases only.');
        }

        $this->start = Utc::of($start);
        $this->end = Utc::of($end);

        if ($this->end <= $this->start) {
            throw InvalidInput::because(\sprintf('The %s phase ends after it starts.', $phase->value));
        }
    }

    public function contains(DateTimeInterface $instant): bool
    {
        return $instant >= $this->start && $instant < $this->end;
    }
}
