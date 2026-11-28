<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\Memory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Card::class)]
#[CoversClass(Memory::class)]
#[CoversClass(InvalidInput::class)]
final class CardTest extends TestCase
{
    public function testANewCardIsDueAtOnceWithoutMemory(): void
    {
        $now = new DateTimeImmutable('2027-01-04T09:00:00Z');
        $card = Card::new('card-1', $now);

        self::assertSame('card-1', $card->id);
        self::assertSame(CardState::New, $card->state);
        self::assertSame($now, $card->due);
        self::assertNull($card->memory());
        self::assertNull($card->step);
        self::assertSame(0, $card->reps);
        self::assertSame(0, $card->lapses);
        self::assertTrue($card->isDue($now));
        self::assertFalse($card->isDue($now->modify('-1 second')));
    }

    public function testAReviewedCardGivesItsMemory(): void
    {
        $last = new DateTimeImmutable('2027-01-04T09:00:00Z');
        $card = new Card('c', CardState::Review, $last->modify('+3 days'), 3.2, 5.5, $last, null, 4, 1);

        $memory = $card->memory();
        self::assertNotNull($memory);
        self::assertSame(3.2, $memory->stability);
        self::assertSame(5.5, $memory->difficulty);
        self::assertFalse($card->isDue($last->modify('+2 days')));
    }

    public function testTheBoundsOfACardAreInclusive(): void
    {
        $last = new DateTimeImmutable('2027-01-04T09:00:00Z');
        $id = str_repeat('x', 255);

        $low = new Card($id, CardState::Learning, $last, 0.001, 1.0, $last, 0, 1_000_000_000, 1_000_000_000);
        self::assertSame(0.001, $low->stability);
        self::assertSame(0, $low->step);

        $high = new Card('c', CardState::Relearning, $last, 36_500.0, 10.0, $last, 9);
        self::assertSame(9, $high->step);
    }

    public function testANewCardMayKeepItsCounts(): void
    {
        $card = new Card('c', CardState::New, new DateTimeImmutable(), reps: 7, lapses: 2);

        self::assertSame(7, $card->reps);
        self::assertSame(2, $card->lapses);
    }

    /**
     * @return iterable<string, array{Closure(DateTimeImmutable): Card, string}>
     */
    public static function invalidCards(): iterable
    {
        yield 'empty identifier' => [static fn (DateTimeImmutable $t): Card => Card::new('', $t), 'A card identifier is from 1 to 255 bytes.'];
        yield 'long identifier' => [static fn (DateTimeImmutable $t): Card => Card::new(str_repeat('é', 128), $t), 'A card identifier is from 1 to 255 bytes.'];
        yield 'negative reviews' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, reps: -1), 'The reviews of a card are from 0 to 1000000000, and its lapses from 0 to its reviews.'];
        yield 'too many reviews' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, reps: 1_000_000_001), 'The reviews of a card are from 0 to 1000000000'];
        yield 'negative lapses' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, reps: 1, lapses: -1), 'its lapses from 0 to its reviews'];
        yield 'more lapses than reviews' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, reps: 1, lapses: 2), 'its lapses from 0 to its reviews'];
        yield 'learning without step' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Learning, $t, 1.0, 5.0, $t), 'A learning or relearning card has a step from 0 to 9; another card has none.'];
        yield 'relearning without step' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Relearning, $t, 1.0, 5.0, $t), 'A learning or relearning card has a step'];
        yield 'review with step' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, 5.0, $t, 0), 'A learning or relearning card has a step'];
        yield 'new with step' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, step: 0), 'A learning or relearning card has a step'];
        yield 'negative step' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Learning, $t, 1.0, 5.0, $t, -1), 'A learning or relearning card has a step'];
        yield 'step ten' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Learning, $t, 1.0, 5.0, $t, 10), 'A learning or relearning card has a step'];
        yield 'new with stability' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, 1.0), 'A new card has no stability, difficulty or last review.'];
        yield 'new with difficulty' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, difficulty: 5.0), 'A new card has no stability'];
        yield 'new with last review' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::New, $t, lastReview: $t), 'A new card has no stability'];
        yield 'review without stability' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, null, 5.0, $t), 'A reviewed card has a stability from 0.001 to 36500 days.'];
        yield 'stability too low' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 0.0009, 5.0, $t), 'A reviewed card has a stability'];
        yield 'stability too high' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 36_500.1, 5.0, $t), 'A reviewed card has a stability'];
        yield 'stability not a number' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, \NAN, 5.0, $t), 'A reviewed card has a stability'];
        yield 'review without difficulty' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, null, $t), 'A reviewed card has a difficulty from 1 to 10.'];
        yield 'difficulty too low' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, 0.99, $t), 'A reviewed card has a difficulty'];
        yield 'difficulty too high' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, 10.01, $t), 'A reviewed card has a difficulty'];
        yield 'review without last review' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, 5.0), 'A reviewed card has a last review, not after it falls due.'];
        yield 'due before last review' => [static fn (DateTimeImmutable $t): Card => new Card('c', CardState::Review, $t, 1.0, 5.0, $t->modify('+1 second')), 'A reviewed card has a last review'];
    }

    /**
     * @param Closure(DateTimeImmutable): Card $build
     */
    #[DataProvider('invalidCards')]
    public function testAnInvalidCardIsRefused(Closure $build, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build(new DateTimeImmutable('2027-01-04T09:00:00Z'));
    }
}
