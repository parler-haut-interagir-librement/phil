<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Benchmark;

use DateTimeImmutable;
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\JsonCodec;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\ReviewQueue;
use Phil\SpacedRepetition\Scheduler;

/**
 * The hot paths of a busy course: a hundred thousand reviews in a row, as a nightly replay under new weights does; the
 * queue of a learner holding a hundred thousand cards — the most one call reads by default —; and decoding ten
 * thousand stored cards.
 */
final readonly class SchedulerBench
{
    private Scheduler $scheduler;

    private ReviewQueue $queue;

    private JsonCodec $codec;

    private DateTimeImmutable $now;

    /** @var list<Card> */
    private array $cards;

    /** @var list<string> */
    private array $encoded;

    public function __construct()
    {
        $this->scheduler = new Scheduler();
        $this->queue = new ReviewQueue($this->scheduler);
        $this->codec = new JsonCodec();
        $this->now = new DateTimeImmutable('2027-03-02T10:00:00Z');
        $start = $this->now->getTimestamp();
        $cards = [];

        for ($i = 0; $i < 100_000; ++$i) {
            if (0 === $i % 10) {
                $cards[] = Card::new('card-'.$i, $this->now);

                continue;
            }

            $stability = 0.5 + ($i % 400);
            $last = $this->now->setTimestamp($start - ($i * 7_919) % 31_536_000);
            $due = $last->setTimestamp($last->getTimestamp() + (int) ($stability * 86_400));
            $cards[] = new Card('card-'.$i, CardState::Review, $due, $stability, 1 + ($i % 90) / 10, $last, null, 1 + $i % 40, $i % 3);
        }

        $this->cards = $cards;
        $this->encoded = array_map($this->codec->encodeCard(...), \array_slice($cards, 0, 10_000));
    }

    public function benchReviewAHundredThousandCards(): int
    {
        $sum = 0;

        foreach ($this->cards as $i => $card) {
            $sum += $this->scheduler->review($card, Rating::from(1 + $i % 4), $this->now)->card->reps;
        }

        return $sum;
    }

    public function benchQueueAHundredThousandCards(): int
    {
        return \count($this->queue->due($this->cards, $this->now, 1_000, 50));
    }

    public function benchDecodeTenThousandCards(): int
    {
        $sum = 0;

        foreach ($this->encoded as $json) {
            $sum += $this->codec->decodeCard($json)->reps;
        }

        return $sum;
    }
}
