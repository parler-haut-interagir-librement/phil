<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use DateTimeImmutable;
use Phil\SpacedRepetition\Exception\InvalidInput;

/**
 * The cards of a session, in the order to show them: the learning and relearning cards that are due, earliest first;
 * then the review cards that are due, the most likely forgotten first, up to a limit; then new cards, in the order
 * given, up to a limit.
 *
 * Missed days carry no penalty: an overdue card is simply reviewed, and its interval grows from what the learner still
 * recalls.
 */
final readonly class ReviewQueue
{
    public const int MAX_CARDS = 100_000;

    public function __construct(
        private Scheduler $scheduler = new Scheduler(),
        private int $maxCards = self::MAX_CARDS,
    ) {
        if ($maxCards < 1 || $maxCards > 10 * self::MAX_CARDS) {
            throw InvalidInput::because('A queue reads from 1 to 1,000,000 cards per call.');
        }
    }

    /**
     * @param iterable<Card> $cards
     *
     * @return list<Card>
     */
    public function due(iterable $cards, DateTimeImmutable $now, int $reviewLimit = 200, int $newLimit = 20): array
    {
        if ($reviewLimit < 0 || $newLimit < 0) {
            throw InvalidInput::because('The limits of a queue are 0 or more.');
        }

        $learning = [];
        $learningDue = [];
        $learningIds = [];
        $reviews = [];
        $recall = [];
        $reviewDue = [];
        $reviewIds = [];
        $new = [];
        $count = 0;
        $instant = $now->getTimestamp();

        foreach ($cards as $card) {
            if (++$count > $this->maxCards) {
                throw InvalidInput::because(\sprintf('A queue reads at most %d cards per call.', $this->maxCards));
            }

            $due = $card->due->getTimestamp();

            if (CardState::New === $card->state) {
                if (\count($new) < $newLimit) {
                    $new[] = $card;
                }
            } elseif ($due > $instant) {
                continue;
            } elseif (CardState::Review === $card->state) {
                $reviews[] = $card;
                $recall[] = (float) $this->scheduler->retrievability($card, $now);
                $reviewDue[] = $due;
                $reviewIds[] = $card->id;
            } else {
                $learning[] = $card;
                $learningDue[] = $due;
                $learningIds[] = $card->id;
            }
        }

        array_multisort($learningDue, \SORT_ASC, \SORT_NUMERIC, $learningIds, \SORT_ASC, \SORT_STRING, $learning);
        array_multisort($recall, \SORT_ASC, \SORT_NUMERIC, $reviewDue, \SORT_ASC, \SORT_NUMERIC, $reviewIds, \SORT_ASC, \SORT_STRING, $reviews);

        return [...$learning, ...\array_slice($reviews, 0, $reviewLimit), ...$new];
    }
}
