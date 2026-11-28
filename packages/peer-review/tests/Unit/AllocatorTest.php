<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit;

use DateTimeImmutable;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Allocator;
use Phil\PeerReview\Conflict;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Exception\Refused;
use Phil\PeerReview\Submission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Allocator::class)]
final class AllocatorTest extends TestCase
{
    /**
     * @return list<Submission>
     */
    private function submissions(int $count): array
    {
        return 0 === $count ? [] : array_map(static fn (int $i): Submission => new Submission('essay-1', 'work-'.$i, 'author-'.$i, null, new DateTimeImmutable('2026-11-03')), range(1, $count));
    }

    /**
     * @param list<Allocation> $allocations
     *
     * @return list<string> the pairs of reviewer and author, as "reviewer>author"
     */
    private function pairs(array $allocations): array
    {
        return array_map(static fn (Allocation $allocation): string => $allocation->reviewer.'>'.str_replace('work-', 'author-', $allocation->submission), $allocations);
    }

    public function testEveryWorkAndEveryReviewerGetExactlyTheNumberAsked(): void
    {
        $allocations = new Allocator()->allocate($this->submissions(7), 3, 'seed');

        self::assertCount(21, $allocations);
        self::assertSame(array_fill_keys(array_map(static fn (int $i): string => 'work-'.$i, range(1, 7)), 3), $this->sorted(array_count_values(array_map(static fn (Allocation $allocation): string => $allocation->submission, $allocations))));
        self::assertSame(array_fill_keys(array_map(static fn (int $i): string => 'author-'.$i, range(1, 7)), 3), $this->sorted(array_count_values(array_map(static fn (Allocation $allocation): string => $allocation->reviewer, $allocations))));
        self::assertCount(21, array_unique($this->pairs($allocations)));

        foreach ($allocations as $allocation) {
            self::assertSame('essay-1', $allocation->activity);
            self::assertNotSame(str_replace('work-', 'author-', $allocation->submission), $allocation->reviewer);
        }
    }

    public function testTheAllocationsComeWorkByWork(): void
    {
        $allocations = new Allocator()->allocate($this->submissions(5), 2, 'seed');

        for ($i = 0; $i < 10; $i += 2) {
            self::assertSame($allocations[$i]->submission, $allocations[$i + 1]->submission);
        }

        self::assertSame(range(0, 9), array_keys($allocations));
    }

    public function testTheSameSeedGivesTheSameAllocationAndAnotherSeedAnother(): void
    {
        $allocator = new Allocator();
        $first = $this->pairs($allocator->allocate($this->submissions(12), 2, 'published-seed'));

        self::assertSame($first, $this->pairs($allocator->allocate($this->submissions(12), 2, 'published-seed')));
        self::assertNotSame($first, $this->pairs($allocator->allocate($this->submissions(12), 2, 'another-seed')));
    }

    public function testTheDrawOfASeedIsPublishedAndStaysTheSame(): void
    {
        self::assertSame(
            ['author-6>author-1', 'author-3>author-1', 'author-3>author-6', 'author-2>author-6', 'author-2>author-3', 'author-4>author-3', 'author-4>author-2', 'author-5>author-2', 'author-5>author-4', 'author-1>author-4', 'author-1>author-5', 'author-6>author-5'],
            $this->pairs(new Allocator()->allocate($this->submissions(6), 2, 'golden')),
        );
    }

    public function testTheLastShuffleTriedIsTheSixtyFourth(): void
    {
        // Five authors and one review each: only the circle author-1, author-2 ... author-5 breaks no conflict, and the
        // seed below finds it at the shuffle numbered 64, the sixty-fifth, which is one too many.
        $allowed = ['author-2>author-1', 'author-3>author-2', 'author-4>author-3', 'author-5>author-4', 'author-1>author-5'];
        $conflicts = [];

        foreach (range(1, 5) as $reviewer) {
            foreach (range(1, 5) as $author) {
                if ($reviewer !== $author && !\in_array('author-'.$reviewer.'>author-'.$author, $allowed, true)) {
                    $conflicts[] = new Conflict('author-'.$reviewer, 'author-'.$author);
                }
            }
        }

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('No allocation avoids the declared conflicts after 64 shuffles');

        new Allocator()->allocate($this->submissions(5), 1, 's178', $conflicts);
    }

    public function testTheOrderTheSubmissionsComeInDoesNotChangeTheDraw(): void
    {
        $allocator = new Allocator();

        self::assertSame(
            $this->sortedList($this->pairs($allocator->allocate($this->submissions(12), 2, 'published-seed'))),
            $this->sortedList($this->pairs($allocator->allocate(array_reverse($this->submissions(12)), 2, 'published-seed'))),
        );
    }

    public function testTheSmallestActivityHasOneWorkMoreThanTheReviewsAsked(): void
    {
        $allocations = new Allocator()->allocate($this->submissions(2), 1, 's');

        self::assertSame(['author-1>author-2', 'author-2>author-1'], $this->sortedList($this->pairs($allocations)));
    }

    public function testDeclaredConflictsAreAvoided(): void
    {
        $conflicts = [];

        for ($i = 2; $i <= 6; ++$i) {
            $conflicts[] = new Conflict('author-1', 'author-'.$i);
        }

        $allocations = new Allocator()->allocate($this->submissions(9), 2, 'seed', $conflicts);
        $pairs = $this->pairs($allocations);

        foreach ($conflicts as $conflict) {
            self::assertNotContains($conflict->reviewer.'>'.$conflict->author, $pairs);
        }

        self::assertCount(18, $allocations);
    }

    public function testAConflictThatNoShuffleAvoidsIsRefused(): void
    {
        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('No allocation avoids the declared conflicts after 64 shuffles; allocate the conflicting works by hand.');

        new Allocator()->allocate($this->submissions(3), 2, 'seed', [new Conflict('author-1', 'author-2')]);
    }

    public function testTooFewWorksAreRefused(): void
    {
        foreach ([[2, 2, '2 reviews per submission need at least 3 submissions; there are 2.'], [0, 0, '0 reviews per submission need at least 1 submissions; there are 0.'], [3, 0, '0 reviews per submission need at least 1 submissions; there are 3.']] as [$count, $reviews, $message]) {
            try {
                new Allocator()->allocate($this->submissions($count), $reviews, 'seed');
                self::fail('Too few works were allocated.');
            } catch (Refused $refused) {
                self::assertSame($message, $refused->getMessage());
            }
        }
    }

    public function testTheSeedIsBounded(): void
    {
        self::assertCount(3, new Allocator()->allocate($this->submissions(3), 1, str_repeat('s', 255)));

        foreach (['', str_repeat('s', 256)] as $seed) {
            try {
                new Allocator()->allocate($this->submissions(3), 1, $seed);
                self::fail('An invalid seed was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('An allocation seed is 1 to 255 bytes.', $invalid->getMessage());
            }
        }
    }

    public function testAnAuthorHasOneWork(): void
    {
        $submissions = [...$this->submissions(3), new Submission('essay-1', 'work-9', 'author-1', null, new DateTimeImmutable())];

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('An allocation spreads one submission per author.');

        new Allocator()->allocate($submissions, 1, 'seed');
    }

    public function testTheNumberOfWorksIsBounded(): void
    {
        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('An allocation spreads at most 10000 submissions.');

        new Allocator()->allocate(array_fill(0, 10_001, $this->submissions(1)[0]), 1, 'seed');
    }

    public function testTenThousandWorksAreAllocated(): void
    {
        self::assertCount(10_000, new Allocator()->allocate($this->submissions(10_000), 1, 'seed'));
    }

    /**
     * @param array<string, int> $counts
     *
     * @return array<string, int>
     */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sortedList(array $values): array
    {
        sort($values);

        return $values;
    }
}
