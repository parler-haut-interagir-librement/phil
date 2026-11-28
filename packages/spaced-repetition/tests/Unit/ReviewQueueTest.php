<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use DateTimeImmutable;
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\ReviewQueue;
use Phil\SpacedRepetition\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReviewQueue::class)]
#[CoversClass(InvalidInput::class)]
final class ReviewQueueTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2027-01-04T09:00:00Z');
    }

    public function testLearningFirstThenTheMostLikelyForgottenThenNew(): void
    {
        $cards = [
            Card::new('new-1', $this->now),
            $this->review('stable', 30.0, '-10 days', '-1 hour'),
            $this->learning('learn-late', '-1 minute'),
            $this->review('fragile', 2.0, '-3 days', '-1 day'),
            Card::new('new-2', $this->now),
            $this->learning('learn-early', '-5 minutes'),
            $this->review('later', 5.0, '-1 day', '+4 days'),
            $this->learning('learn-later', '+5 minutes'),
        ];

        self::assertSame(
            ['learn-early', 'learn-late', 'fragile', 'stable', 'new-1', 'new-2'],
            $this->ids(new ReviewQueue()->due($cards, $this->now)),
        );
    }

    public function testACardDueNowIsIn(): void
    {
        $cards = [$this->review('now', 3.0, '-3 days', '+0 seconds'), $this->learning('step', '+0 seconds')];

        self::assertSame(['step', 'now'], $this->ids(new ReviewQueue()->due($cards, $this->now)));
    }

    public function testTiesFallToTheEarliestDueThenTheIdentifier(): void
    {
        $cards = [
            $this->review('b', 3.0, '-3 days', '-1 hour'),
            $this->review('a', 3.0, '-3 days', '-1 hour'),
            $this->review('c', 3.0, '-3 days', '-2 hours'),
            $this->learning('y', '-1 minute'),
            $this->learning('x', '-1 minute'),
        ];

        self::assertSame(['x', 'y', 'c', 'a', 'b'], $this->ids(new ReviewQueue()->due($cards, $this->now)));
    }

    public function testTheLimitsCutReviewsAndNewCardsButNotLearning(): void
    {
        $cards = [
            $this->learning('l1', '-1 minute'),
            $this->learning('l2', '-2 minutes'),
            $this->review('r1', 1.0, '-5 days', '-1 hour'),
            $this->review('r2', 9.0, '-5 days', '-1 hour'),
            $this->review('r3', 20.0, '-5 days', '-1 hour'),
            Card::new('n1', $this->now),
            Card::new('n2', $this->now),
            Card::new('n3', $this->now),
        ];
        $queue = new ReviewQueue();

        self::assertSame(['l2', 'l1', 'r1', 'r2', 'n1'], $this->ids($queue->due($cards, $this->now, 2, 1)));
        self::assertSame(['l2', 'l1'], $this->ids($queue->due($cards, $this->now, 0, 0)));
    }

    public function testACardNotYetDueDoesNotStopTheOnesAfterIt(): void
    {
        $cards = [
            $this->review('later', 5.0, '-1 day', '+4 days'),
            $this->learning('step', '-1 minute'),
            $this->review('now', 3.0, '-3 days', '-1 hour'),
        ];

        self::assertSame(['step', 'now'], $this->ids(new ReviewQueue()->due($cards, $this->now)));
    }

    public function testTheDefaultLimitsAre200ReviewsAnd20NewCards(): void
    {
        $cards = [];

        for ($i = 0; $i < 201; ++$i) {
            $cards[] = $this->review(\sprintf('r%03d', $i), 3.0, '-3 days', '-1 hour');
        }

        for ($i = 0; $i < 21; ++$i) {
            $cards[] = Card::new(\sprintf('n%02d', $i), $this->now);
        }

        $ids = $this->ids(new ReviewQueue()->due($cards, $this->now));

        self::assertCount(220, $ids);
        self::assertCount(200, array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'r')));
        self::assertCount(20, array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'n')));
        self::assertSame('r199', $ids[199]);
        self::assertSame('n19', $ids[219]);
    }

    public function testTheCardsOfACallAreBounded(): void
    {
        $queue = new ReviewQueue(new Scheduler(), 2);
        $two = [Card::new('a', $this->now), Card::new('b', $this->now)];

        self::assertCount(2, $queue->due($two, $this->now));

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A queue reads at most 2 cards per call.');

        $queue->due([...$two, Card::new('c', $this->now)], $this->now, 10, 0);
    }

    public function testTheBoundsOfAQueue(): void
    {
        self::assertSame([], new ReviewQueue(maxCards: 1)->due([], $this->now));
        self::assertSame([], new ReviewQueue(maxCards: 1_000_000)->due([], $this->now));

        foreach ([0, 1_000_001] as $max) {
            try {
                new ReviewQueue(maxCards: $max);
                self::fail('The queue accepted '.$max.' cards.');
            } catch (InvalidInput $exception) {
                self::assertSame('A queue reads from 1 to 1,000,000 cards per call.', $exception->getMessage());
            }
        }
    }

    public function testNegativeLimitsAreRefused(): void
    {
        foreach ([[-1, 0], [0, -1]] as [$reviews, $new]) {
            try {
                new ReviewQueue()->due([], $this->now, $reviews, $new);
                self::fail('The queue accepted a negative limit.');
            } catch (InvalidInput $exception) {
                self::assertSame('The limits of a queue are 0 or more.', $exception->getMessage());
            }
        }
    }

    private function review(string $id, float $stability, string $last, string $due): Card
    {
        return new Card($id, CardState::Review, $this->now->modify($due), $stability, 5.0, $this->now->modify($last), null, 3);
    }

    private function learning(string $id, string $due): Card
    {
        return new Card($id, CardState::Learning, $this->now->modify($due), 1.0, 5.0, $this->now->modify('-1 hour'), 0, 1);
    }

    /**
     * @param list<Card> $cards
     *
     * @return list<string>
     */
    private function ids(array $cards): array
    {
        return array_map(static fn (Card $card): string => $card->id, $cards);
    }
}
