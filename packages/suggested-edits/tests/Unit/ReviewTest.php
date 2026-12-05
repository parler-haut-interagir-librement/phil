<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use DateTimeImmutable;
use Phil\SuggestedEdits\Exception\ChangeNotApplicable;
use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Merger;
use Phil\SuggestedEdits\Review;
use Phil\SuggestedEdits\SuggestedChange;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Review::class)]
#[CoversClass(ChangeNotApplicable::class)]
#[CoversClass(InvalidSuggestion::class)]
final class ReviewTest extends TestCase
{
    private const string BASE = 'The quick brown fox jumps over the lazy dog.';

    private const string PROPOSED = 'The quick red fox jumps over the lazy cat.';

    public function testOnAnUnchangedContentEveryChangeGivesTheProposedText(): void
    {
        $review = $this->review(self::BASE);

        self::assertFalse($review->isOutdated());
        self::assertFalse($review->isStale());
        self::assertCount(2, $review->applicable());
        self::assertSame([], $review->stale());
        self::assertSame(self::PROPOSED, $review->merged());
        self::assertSame(self::PROPOSED, $review->merged([1, 0]));
    }

    public function testSomeChangesOnly(): void
    {
        $review = $this->review(self::BASE);

        self::assertSame('The quick red fox jumps over the lazy dog.', $review->merged([0]));
        self::assertSame('The quick brown fox jumps over the lazy cat.', $review->merged([1]));
        self::assertSame([1], array_map(static fn (SuggestedChange $change): int => $change->index, $review->chosen([1])));
    }

    public function testAMovedContentKeepsItsOwnChanges(): void
    {
        $review = $this->review('A quick brown fox leaps over the lazy dog!');

        self::assertTrue($review->isOutdated());
        self::assertFalse($review->isStale());
        self::assertSame('A quick red fox leaps over the lazy cat!', $review->merged());
    }

    public function testAStaleChangeIsLeftOutOrRefused(): void
    {
        $review = $this->review('The quick green fox jumps over the lazy dog.');

        self::assertTrue($review->isStale());
        self::assertSame([0], array_map(static fn (SuggestedChange $change): int => $change->index, $review->stale()));
        self::assertSame([1], array_map(static fn (SuggestedChange $change): int => $change->index, $review->applicable()));
        self::assertSame('The quick green fox jumps over the lazy cat.', $review->merged([1]));

        try {
            $review->merged();
            self::fail('A stale change was merged.');
        } catch (ChangeNotApplicable $changeNotApplicable) {
            self::assertSame([0], $changeNotApplicable->changes);
            self::assertSame('The content changed at the place of the changes 0 since the suggestion was made.', $changeNotApplicable->getMessage());
        }
    }

    public function testTheStaleChangesAreAList(): void
    {
        $review = $this->review('The quick brown fox jumps over the lazy bird.');

        self::assertSame([1], array_map(static fn (SuggestedChange $change): int => $change->index, $review->stale()));
        self::assertSame([0], array_map(static fn (SuggestedChange $change): int => $change->index, $review->applicable()));
    }

    public function testEveryStaleChangeIsNamed(): void
    {
        $review = $this->review('The quick green fox jumps over the lazy bird.');

        $this->expectExceptionObject(new ChangeNotApplicable([0, 1]));

        $review->chosen([1, 0]);
    }

    public function testAnEmptyListIsRefused(): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('The changes kept are listed once each, at least one.');

        $this->review(self::BASE)->merged([]);
    }

    public function testARepeatedIndexIsRefused(): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('The changes kept are listed once each, at least one.');

        $this->review(self::BASE)->merged([0, 0]);
    }

    public function testAnUnknownIndexIsRefused(): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('The suggestion has no change 2.');

        $this->review(self::BASE)->merged([0, 2]);
    }

    private function review(string $current): Review
    {
        $suggestion = new Suggestion('01J', Target::of('answer:1'), 'alice', self::BASE, self::PROPOSED, Tokenizer::Words, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'));

        return new Review($suggestion, $current, new Merger()->changes(self::BASE, self::PROPOSED, $current));
    }
}
