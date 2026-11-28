<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use DateTimeImmutable;
use Phil\SpacedRepetition\Exception\InvalidInput;

/**
 * One review of one card: what an application keeps to show a learner's history, to replay a card under new weights,
 * and to feed an optimiser. It holds identifiers and figures only, never what the card asks.
 */
final readonly class ReviewLog
{
    /** A day, in milliseconds. */
    public const int MAX_DURATION_MS = 86_400_000;

    /**
     * @param int      $elapsedDays the whole days since the previous review, 0 for the first one
     * @param int|null $durationMs  how long the learner took to answer, when the application measures it
     */
    public function __construct(
        public string $cardId,
        public Rating $rating,
        public DateTimeImmutable $reviewedAt,
        public CardState $stateBefore,
        public CardState $stateAfter,
        public int $elapsedDays,
        public DateTimeImmutable $due,
        public float $stability,
        public float $difficulty,
        public ?int $durationMs = null,
    ) {
        Card::checkId($cardId);

        if ($elapsedDays < 0 || $elapsedDays > 10 * Parameters::MAX_INTERVAL) {
            throw InvalidInput::because('The days elapsed before a review are from 0 to 365,000.');
        }

        if (null !== $durationMs && ($durationMs < 0 || $durationMs > self::MAX_DURATION_MS)) {
            throw InvalidInput::because('The duration of a review is from 0 to 86,400,000 milliseconds.');
        }

        if (CardState::New === $stateAfter || $due < $reviewedAt) {
            throw InvalidInput::because('A reviewed card is no longer new, and falls due after its review.');
        }

        if (!($stability >= Fsrs::MIN_STABILITY) || !($stability <= Fsrs::MAX_STABILITY) || (!($difficulty >= Fsrs::MIN_DIFFICULTY) || !($difficulty <= Fsrs::MAX_DIFFICULTY))) {
            throw InvalidInput::because('The stability and difficulty after a review are within their bounds.');
        }
    }
}
