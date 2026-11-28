<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\ReviewLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReviewLog::class)]
#[CoversClass(InvalidInput::class)]
final class ReviewLogTest extends TestCase
{
    public function testTheBoundsOfALogAreInclusive(): void
    {
        $at = new DateTimeImmutable('2027-01-04T09:00:00Z');

        $low = new ReviewLog(str_repeat('x', 255), Rating::Again, $at, CardState::New, CardState::Learning, 0, $at, 0.001, 1.0, 0);
        self::assertSame(0, $low->durationMs);
        self::assertSame(0, $low->elapsedDays);

        $high = new ReviewLog('c', Rating::Easy, $at, CardState::Review, CardState::Review, 365_000, $at->modify('+1 day'), 36_500.0, 10.0, 86_400_000);
        self::assertSame(86_400_000, $high->durationMs);
        self::assertSame(365_000, $high->elapsedDays);
        self::assertNull(new ReviewLog('c', Rating::Good, $at, CardState::New, CardState::Review, 0, $at, 1.0, 5.0)->durationMs);
    }

    /**
     * @return iterable<string, array{Closure(DateTimeImmutable): ReviewLog, string}>
     */
    public static function invalidLogs(): iterable
    {
        yield 'empty card' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 1.0, 5.0), 'A card identifier is from 1 to 255 bytes.'];
        yield 'negative days' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, -1, $t, 1.0, 5.0), 'The days elapsed before a review are from 0 to 365,000.'];
        yield 'too many days' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 365_001, $t, 1.0, 5.0), 'The days elapsed before a review'];
        yield 'negative duration' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 1.0, 5.0, -1), 'The duration of a review is from 0 to 86,400,000 milliseconds.'];
        yield 'long duration' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 1.0, 5.0, 86_400_001), 'The duration of a review'];
        yield 'new after' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::New, 0, $t, 1.0, 5.0), 'A reviewed card is no longer new, and falls due after its review.'];
        yield 'due before' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t->modify('-1 second'), 1.0, 5.0), 'A reviewed card is no longer new'];
        yield 'low stability' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 0.0009, 5.0), 'The stability and difficulty after a review are within their bounds.'];
        yield 'high stability' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 36_500.1, 5.0), 'The stability and difficulty'];
        yield 'low difficulty' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 1.0, 0.9), 'The stability and difficulty'];
        yield 'high difficulty' => [static fn (DateTimeImmutable $t): ReviewLog => new ReviewLog('c', Rating::Good, $t, CardState::New, CardState::Review, 0, $t, 1.0, 10.1), 'The stability and difficulty'];
    }

    /**
     * @param Closure(DateTimeImmutable): ReviewLog $build
     */
    #[DataProvider('invalidLogs')]
    public function testAnInvalidLogIsRefused(Closure $build, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build(new DateTimeImmutable('2027-01-04T09:00:00Z'));
    }
}
