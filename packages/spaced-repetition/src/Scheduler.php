<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use DateTimeImmutable;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\Fuzz\FuzzSourceInterface;
use Phil\SpacedRepetition\Fuzz\HashedFuzz;

/**
 * Schedules cards: applies a review, previews the four answers, gives the probability of recall, forgets a card and
 * replays a card's logs under the current parameters.
 *
 * Without state: the instant is always given, the spread comes from a stateless source, and the same review of the same
 * card gives the same card on every server and in a long-running worker.
 */
final readonly class Scheduler
{
    public const int SECONDS_PER_DAY = 86_400;

    public const int MAX_REPLAYED_LOGS = 100_000;

    private Fsrs $fsrs;

    public function __construct(
        private Parameters $parameters = new Parameters(),
        private FuzzSourceInterface $fuzz = new HashedFuzz(),
    ) {
        $this->fsrs = new Fsrs($parameters);
    }

    /**
     * The card after the learner answered `$rating` at `$now`, and the log of that review. An instant before the last
     * review, as a skewed clock gives, counts as no time elapsed.
     */
    public function review(Card $card, Rating $rating, DateTimeImmutable $now, ?int $durationMs = null): ReviewOutcome
    {
        $elapsedDays = $card->lastReview instanceof DateTimeImmutable
            ? max(0, intdiv($now->getTimestamp() - $card->lastReview->getTimestamp(), self::SECONDS_PER_DAY))
            : 0;
        $memory = $this->fsrs->next(
            $card->memory(),
            $elapsedDays,
            $rating,
            0 === $elapsedDays && $this->parameters->enableShortTerm,
        );
        $reps = $card->reps + 1;

        [$state, $step, $wait] = match ($card->state) {
            CardState::New => $this->stepped($this->parameters->learningSteps, 0, $rating, CardState::Learning),
            CardState::Learning => $this->stepped($this->parameters->learningSteps, $card->step ?? 0, $rating, CardState::Learning),
            CardState::Relearning => $this->stepped($this->parameters->relearningSteps, $card->step ?? 0, $rating, CardState::Relearning),
            CardState::Review => Rating::Again === $rating && [] !== $this->parameters->relearningSteps
                ? [CardState::Relearning, 0, $this->parameters->relearningSteps[0]]
                : [CardState::Review, null, null],
        };

        $wait ??= $this->intervalDays($memory->stability, $card->id, $reps) * self::SECONDS_PER_DAY;
        $lapses = $card->lapses + (CardState::Review === $card->state && Rating::Again === $rating ? 1 : 0);
        $due = $now->setTimestamp($now->getTimestamp() + $wait);
        $next = new Card($card->id, $state, $due, $memory->stability, $memory->difficulty, $now, $step, $reps, $lapses);

        return new ReviewOutcome($next, new ReviewLog(
            $card->id,
            $rating,
            $now,
            $card->state,
            $state,
            $elapsedDays,
            $due,
            $memory->stability,
            $memory->difficulty,
            $durationMs,
        ));
    }

    /**
     * What each of the four answers would give at `$now`, keyed by the value of the rating, from Again to Easy: the
     * waits a review screen shows on its buttons.
     *
     * @return array<int, ReviewOutcome>
     */
    public function preview(Card $card, DateTimeImmutable $now): array
    {
        $outcomes = [];

        foreach (Rating::cases() as $rating) {
            $outcomes[$rating->value] = $this->review($card, $rating, $now);
        }

        return $outcomes;
    }

    /**
     * The probability that the learner recalls the card at `$now`, from the fractional days since its last review; null
     * for a new card.
     */
    public function retrievability(Card $card, DateTimeImmutable $now): ?float
    {
        if (!$card->lastReview instanceof DateTimeImmutable || null === $card->stability) {
            return null;
        }

        // An instant before the last review gives a negative figure, which the curve reads as no time elapsed.
        $elapsed = ($now->getTimestamp() - $card->lastReview->getTimestamp()) / self::SECONDS_PER_DAY;

        return $this->fsrs->retrievability($elapsed, $card->stability);
    }

    /**
     * The card back to new, due at `$now`; its counts of reviews and lapses stay.
     */
    public function forget(Card $card, DateTimeImmutable $now): Card
    {
        return new Card($card->id, CardState::New, $now, reps: $card->reps, lapses: $card->lapses);
    }

    /**
     * The card that the logs give under the current parameters, from a new card created at `$createdAt`: what an
     * application stores again after the learner's weights change. The logs are those of this card, in the order of
     * their reviews.
     *
     * @param iterable<ReviewLog> $logs
     */
    public function replay(string $cardId, DateTimeImmutable $createdAt, iterable $logs, int $maxLogs = self::MAX_REPLAYED_LOGS): Card
    {
        $card = Card::new($cardId, $createdAt);
        $count = 0;
        $previous = $createdAt;

        foreach ($logs as $log) {
            if (++$count > $maxLogs) {
                throw InvalidInput::because(\sprintf('A replay reads at most %d logs.', $maxLogs));
            }

            if ($log->cardId !== $cardId) {
                throw InvalidInput::because('A replay reads the logs of one card.');
            }

            if ($log->reviewedAt < $previous) {
                throw InvalidInput::because('A replay reads the logs in the order of their reviews, after the card was created.');
            }

            $card = $this->review($card, $log->rating, $log->reviewedAt, $log->durationMs)->card;
            $previous = $log->reviewedAt;
        }

        return $card;
    }

    /**
     * The state, step and wait in seconds of a card going through `$steps`; a null wait graduates it to review.
     *
     * @param list<int> $steps
     *
     * @return array{CardState, int|null, int|null}
     */
    private function stepped(array $steps, int $step, Rating $rating, CardState $stepping): array
    {
        $count = \count($steps);

        if (0 === $count || Rating::Easy === $rating) {
            return [CardState::Review, null, null];
        }

        // Steps shortened since the card entered them: the card stands on the last one left.
        $step = min($step, $count - 1);
        // A card never holds a negative step; the lower bound only tells the analyser so.
        $step = max(0, $step);

        return match ($rating) {
            Rating::Again => [$stepping, 0, $steps[0]],
            Rating::Hard => [$stepping, $step, match (true) {
                1 === $count => min(Parameters::MAX_STEP_SECONDS, intdiv($steps[0] * 3, 2)),
                0 === $step => intdiv($steps[0] + $steps[1], 2),
                default => $steps[$step],
            }],
            default => $step + 1 < $count ? [$stepping, $step + 1, $steps[$step + 1]] : [CardState::Review, null, null],
        };
    }

    /**
     * The interval in whole days at which recall falls to the desired retention, from 1 to the maximum interval, spread
     * when fuzz is on and the interval is three days or more.
     */
    private function intervalDays(float $stability, string $cardId, int $reps): int
    {
        $maximum = $this->parameters->maximumInterval;
        $days = (int) min($maximum, max(1, round($this->fsrs->interval($stability, $this->parameters->desiredRetention))));

        if (!$this->parameters->enableFuzz || $days < 3) {
            return $days;
        }

        // The spread grows with the interval: 15 % of the days up to a week, 10 % up to twenty, 5 % beyond.
        $ramp = max(0, min($days, 20) - 7);
        $delta = 1.0 + 0.15 * (min($days, 7) - 2.5) + 0.10 * $ramp + 0.05 * max(0, $days - 20);
        $high = (int) min($maximum, round($days + $delta));
        $low = (int) min($high, round($days - $delta));

        return $low + (int) floor($this->fuzz->fraction($cardId, $reps) * ($high - $low + 1));
    }
}
